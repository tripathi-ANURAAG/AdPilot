import secrets
from contextlib import asynccontextmanager, nullcontext
from pathlib import Path
from threading import Lock
from typing import Annotated, Literal, Self

import pymysql
from fastapi import FastAPI, Form, HTTPException, Request, UploadFile
from fastapi.responses import JSONResponse
from pydantic import BaseModel, ConfigDict, Field, StringConstraints, model_validator
from qdrant_client import QdrantClient
from qdrant_client.http.exceptions import ApiException, ResponseHandlingException

from .config import Settings
from .llm_client import AdCopy, LLMClient, ProviderError
from .rag_brand import BrandStore, InvalidDocument, MAX_PDF_BYTES, banned_word_passed
from .sql_guard import QueryRejected, ask_database

ClientID = Annotated[int, Field(gt=0, lt=2**63)]
Region = Annotated[str, StringConstraints(pattern=r"^[A-Z]{2}$")]
Term = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=255)]


class AnalyticsRequest(BaseModel):
    offline: bool = Field(default=False, strict=True)
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True)
    client_id: ClientID = Field(strict=True)
    question: str | None = Field(default=None, min_length=1, max_length=2000)
    sql: str | None = Field(default=None, min_length=1, max_length=8192)

    @model_validator(mode="after")
    def one_input(self) -> Self:
        if (self.question is None) == (self.sql is None):
            raise ValueError("Supply exactly one of question or sql")
        return self


class DraftRequest(BaseModel):
    offline: bool = Field(default=False, strict=True)
    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True)
    client_id: ClientID = Field(strict=True)
    campaign_id: Term = Field(max_length=128)
    region_code: Region
    locale: str = Field(pattern=r"^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$", max_length=35)
    brief: str = Field(min_length=1, max_length=3000)
    focus: Literal["action", "value", "question", "discovery", "invitation"] | None = None
    banned_words_json: list[Term] = Field(max_length=1000)


class CopyCheck(BaseModel):
    model_config = ConfigDict(extra="forbid")
    client_id: ClientID = Field(strict=True)
    copy_text: AdCopy
    banned_words_json: list[Term] = Field(max_length=1000)


def open_store(config: Settings) -> tuple[QdrantClient, str]:
    if config.QDRANT_MODE == "local":
        # Relative paths always refer to the project, even when launched from ai_worker/.
        directory = (Path(__file__).resolve().parents[2] / config.QDRANT_STORAGE_PATH).resolve()
        directory.mkdir(parents=True, exist_ok=True)
        return QdrantClient(path=str(directory), force_disable_check_same_thread=True), "local"
    if config.QDRANT_URL == ":memory:":
        return QdrantClient(":memory:"), "memory"
    client = QdrantClient(url=config.QDRANT_URL, timeout=3, check_compatibility=False)
    if config.QDRANT_FALLBACK_MEMORY:
        try:
            client.collection_exists(config.QDRANT_COLLECTION)
        except ResponseHandlingException:
            client.close()
            return QdrantClient(":memory:"), "memory"
    return client, "server"


def create_app(settings: Settings | None = None, qdrant: QdrantClient | None = None) -> FastAPI:
    @asynccontextmanager
    async def lifespan(app: FastAPI):
        config = settings or Settings.from_env()
        client, mode = open_store(config) if qdrant is None else (qdrant, "injected")
        try:
            app.state.config = config
            app.state.qdrant_mode = mode
            app.state.store = BrandStore(client, config.QDRANT_COLLECTION)
            # FastAPI runs synchronous endpoints on different threads. Serialize
            # access to the embedded client's shared SQLite connection.
            app.state.store_lock = Lock() if mode == "local" else nullcontext()
            if mode == "local":
                app.state.store.ensure_collection()
            app.state.llm = LLMClient(config)
            app.state.offline = LLMClient(config.model_copy(update={"GEMINI_API_KEY": None, "OPENAI_API_KEY": None}))
            yield
        finally:
            if qdrant is None:
                client.close()

    app = FastAPI(lifespan=lifespan, docs_url=None, redoc_url=None, openapi_url=None)

    @app.middleware("http")
    async def authenticate(request: Request, call_next):
        if request.method != "GET" or request.url.path != "/health":
            token = app.state.config.INTERNAL_API_TOKEN.get_secret_value()
            headers = request.headers.getlist("X-Internal-Token")
            if len(headers) != 1 or not secrets.compare_digest(headers[0].encode(), token.encode()):
                return JSONResponse({"detail": "Invalid internal token"}, status_code=401)
        return await call_next(request)

    @app.exception_handler(ApiException)
    async def qdrant_failure(request: Request, error: ApiException):
        return JSONResponse({"detail": "Brand store unavailable"}, status_code=503)

    @app.exception_handler(ProviderError)
    async def provider_failure(request: Request, error: ProviderError):
        return JSONResponse({"detail": "Generation failed", "code": error.code},
                            status_code=504 if error.code == "timeout" else 502)

    @app.get("/health")
    def health():
        store = app.state.store
        with app.state.store_lock:
            store.client.collection_exists(store.collection)
        return {"status": "ok", "qdrant": app.state.qdrant_mode}

    @app.post("/ask-analytics")
    def analytics(body: AnalyticsRequest):
        model = app.state.offline if body.offline else app.state.llm
        sql = body.sql or model.analytics(body.question)
        try:
            return ask_database(app.state.config, body.client_id, sql)
        except QueryRejected as error:
            raise HTTPException(422, str(error)) from error
        except pymysql.MySQLError as error:
            if error.args and error.args[0] in {3024, 2013}:
                raise HTTPException(504, "Analytics timed out") from error
            if isinstance(error, pymysql.ProgrammingError):
                raise HTTPException(422, "Invalid analytics query") from error
            raise HTTPException(503, "Analytics database unavailable") from error

    @app.post("/index-brand-doc")
    def index_brand_doc(client_id: Annotated[ClientID, Form()],
                        region_code: Annotated[Region, Form()], file: UploadFile):
        filename = (file.filename or "").replace("\\", "/").split("/")[-1]
        if not filename or len(filename) > 255:
            raise HTTPException(422, "Invalid filename")
        data = file.file.read(MAX_PDF_BYTES + 1)
        if len(data) > MAX_PDF_BYTES:
            raise HTTPException(413, "PDF exceeds 10 MiB")
        try:
            with app.state.store_lock:
                count = app.state.store.index(client_id, region_code, filename, data)
        except InvalidDocument as error:
            raise HTTPException(422, str(error)) from error
        return {"client_id": client_id, "region_code": region_code,
                "filename": filename, "chunk_count": count}

    @app.post("/draft-localized-copy")
    def draft(body: DraftRequest):
        with app.state.store_lock:
            context = app.state.store.search(body.client_id, body.region_code, body.brief)
        model = app.state.offline if body.offline else app.state.llm
        copy = model.draft(
            body.brief, body.locale, body.region_code, context, body.banned_words_json, body.focus,
        )
        if not banned_word_passed(copy, body.banned_words_json):
            return JSONResponse({"detail": "Copy contains banned wording",
                                 "banned_word_passed": False}, status_code=422)
        return {
            **body.model_dump(exclude={"brief", "banned_words_json", "focus", "offline"}), **copy.model_dump(),
            "banned_word_passed": True, "status": "pending_review", "chunks_used": len(context),
        }

    @app.post("/check-copy")
    def check_copy(body: CopyCheck):
        return {"client_id": body.client_id,
                "banned_word_passed": banned_word_passed(body.copy_text, body.banned_words_json)}

    return app


app = create_app()

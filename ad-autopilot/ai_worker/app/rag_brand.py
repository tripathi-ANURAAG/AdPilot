import hashlib
import io
import re
import unicodedata
import uuid
from collections import Counter

from pypdf import PdfReader
from qdrant_client import QdrantClient, models
from qdrant_client.http.exceptions import UnexpectedResponse

from .llm_client import AdCopy

MAX_PDF_BYTES = 10 * 1024 * 1024
MAX_TEXT = 500_000
VECTOR_SIZE = 1024


class InvalidDocument(ValueError):
    """PDF cannot be safely indexed."""


def chunk_pdf(data: bytes, size: int = 1000, overlap: int = 150) -> list[str]:
    if not 0 <= overlap < size:
        raise ValueError("Invalid overlap")
    if len(data) > MAX_PDF_BYTES or not data.startswith(b"%PDF-"):
        raise InvalidDocument("Expected a PDF of at most 10 MiB")
    pages = []
    length = 0
    try:
        pdf = PdfReader(io.BytesIO(data))
        if pdf.is_encrypted or len(pdf.pages) > 200:
            raise InvalidDocument("Expected an unencrypted PDF of at most 200 pages")
        for page in pdf.pages:
            text = " ".join((page.extract_text() or "").split())
            length += len(text)
            if length > MAX_TEXT:
                raise InvalidDocument("PDF contains too much text")
            if text:
                pages.append(text)
    except InvalidDocument:
        raise
    except Exception as error:
        # Malformed PDF objects can raise built-in exceptions as well as PdfReadError.
        raise InvalidDocument("Cannot extract PDF text") from error
    if not pages:
        raise InvalidDocument("PDF has no extractable text")
    text = "\n\n".join(pages)
    chunks = []
    start = 0
    while start < len(text):
        end = min(start + size, len(text))
        chunks.append(text[start:end])
        if end == len(text):
            break
        start = end - overlap
    return chunks


def normalize(value: str) -> str:
    value = unicodedata.normalize("NFKC", value).casefold()
    value = "".join(c for c in value if unicodedata.category(c) != "Cf")
    return " ".join(value.split())


def banned_word_passed(copy: AdCopy, banned: list[str]) -> bool:
    combined = normalize(f"{copy.headline} {copy.body_text}")
    return not any(term in combined for word in banned if (term := normalize(word)))


def vectorize(text: str) -> list[float]:
    """Stable feature hashing for offline lexical retrieval, including CJK trigrams."""
    vector = [0.0] * VECTOR_SIZE
    tokens = re.findall(r"\w+", normalize(text))
    features = Counter(tokens)
    for token in tokens:
        features.update(token[i:i + 3] for i in range(len(token) - 2))
    for term, count in features.items():
        digest = hashlib.blake2s(term.encode(), digest_size=4).digest()
        slot = int.from_bytes(digest, "big") % VECTOR_SIZE
        vector[slot] += count ** 0.5
    return vector


def _scope(client_id: int, region_code: str) -> dict:
    if type(client_id) is not int or not 0 < client_id < 2**64 or not re.fullmatch("[A-Z]{2}", region_code):
        raise ValueError("Both client_id and region_code are required")
    return {"client_id": client_id, "region_code": region_code}


class BrandStore:
    def __init__(self, client: QdrantClient, collection: str):
        self.client = client
        self.collection = collection

    def ensure_collection(self) -> None:
        if self.client.collection_exists(self.collection):
            return
        try:
            self.client.create_collection(
                collection_name=self.collection,
                vectors_config=models.VectorParams(size=VECTOR_SIZE, distance=models.Distance.COSINE),
            )
        except UnexpectedResponse as error:
            if error.status_code != 409:
                raise

    def index(self, client_id: int, region_code: str, filename: str, data: bytes) -> int:
        scope = _scope(client_id, region_code)
        chunks = chunk_pdf(data)
        self.ensure_collection()
        document = hashlib.sha256(data).hexdigest()
        # Include both scope fields in every key so an identical PDF cannot overwrite another tenant.
        for start in range(0, len(chunks), 32):
            points = []
            for i, chunk in enumerate(chunks[start:start + 32], start):
                key = f"{client_id}/{region_code}/{document}/{i}"
                points.append(models.PointStruct(
                    id=str(uuid.uuid5(uuid.NAMESPACE_URL, key)), vector=vectorize(chunk),
                    payload={**scope, "filename": filename, "chunk_index": i,
                             "document_sha256": document, "text": chunk},
                ))
            self.client.upsert(collection_name=self.collection, points=points, wait=True)
        return len(chunks)

    def search(self, client_id: int, region_code: str, brief: str) -> list[str]:
        scope = _scope(client_id, region_code)
        if not self.client.collection_exists(self.collection):
            return []
        filters = models.Filter(must=[
            models.FieldCondition(key=key, match=models.MatchValue(value=value))
            for key, value in scope.items()
        ])
        hits = self.client.query_points(
            collection_name=self.collection, query=vectorize(brief), query_filter=filters,
            limit=4, with_payload=True, with_vectors=False,
        ).points
        excerpts = []
        for hit in hits:
            payload = hit.payload or {}
            if all(payload.get(key) == value for key, value in scope.items()):
                excerpts.append(payload["text"])
        return excerpts

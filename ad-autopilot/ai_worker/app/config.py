import os
from typing import Literal

from pydantic import BaseModel, ConfigDict, Field, SecretStr


class Settings(BaseModel):
    model_config = ConfigDict(frozen=True, hide_input_in_errors=True)

    MYSQL_HOST: str = Field(default="mysql", min_length=1)
    MYSQL_PORT: int = Field(default=3306, ge=1, le=65535)
    MYSQL_DB: str = Field(default="ad_autopilot", min_length=1)
    MYSQL_RO_USER: Literal["ai_readonly"] = "ai_readonly"
    MYSQL_RO_PASSWORD: SecretStr = Field(min_length=1)
    QDRANT_MODE: Literal["server", "local"] = "server"
    QDRANT_STORAGE_PATH: str = Field(default="storage/qdrant", min_length=1)
    QDRANT_URL: str = Field(default="http://qdrant:6333", min_length=1)
    QDRANT_FALLBACK_MEMORY: bool = False
    QDRANT_COLLECTION: str = Field(default="brand_documents", min_length=1)
    INTERNAL_API_TOKEN: SecretStr = Field(min_length=1)
    GEMINI_API_KEY: SecretStr | None = None
    OPENAI_API_KEY: SecretStr | None = None
    GEMINI_MODEL: str = "gemini-3.5-flash"
    OPENAI_MODEL: str = "gpt-4.1-mini"
    SQL_MAX_ROWS: int = Field(default=100, ge=1)
    SQL_TIMEOUT_SECONDS: int = Field(default=5, ge=1, le=60)

    @classmethod
    def from_env(cls) -> "Settings":
        return cls.model_validate({k: os.environ[k] for k in cls.model_fields if k in os.environ})

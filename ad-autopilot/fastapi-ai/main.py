import os
from http.client import HTTPException as HTTPError
from typing import Literal
from urllib.request import urlopen

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel


app = FastAPI(title="Ad Autopilot AI")
qdrant_url = os.environ["QDRANT_URL"].rstrip("/")


class Health(BaseModel):
    status: Literal["ok"]


@app.get("/health")
def health() -> Health:
    try:
        with urlopen(f"{qdrant_url}/readyz", timeout=2) as response:
            if response.status != 200:
                raise HTTPException(503, "Qdrant unavailable")
    except (OSError, HTTPError) as error:
        raise HTTPException(503, "Qdrant unavailable") from error
    return Health(status="ok")

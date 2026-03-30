from fastapi import HTTPException, Security
from fastapi.security import APIKeyHeader

from .config import settings

_api_key_header = APIKeyHeader(name="X-API-Key", auto_error=False)


async def verify_api_key(api_key: str = Security(_api_key_header)) -> str:
    if not settings.api_key:
        raise HTTPException(500, "API_KEY not configured on server")
    if not api_key or api_key != settings.api_key:
        raise HTTPException(401, "Invalid or missing API key")
    return api_key

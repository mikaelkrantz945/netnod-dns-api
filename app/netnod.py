"""Netnod DNSNODE API v3 client."""

import httpx

from .config import settings

_TIMEOUT = 30.0


def _headers() -> dict:
    return {
        "Authorization": f"Token {settings.netnod_api_token}",
        "Content-Type": "application/json",
    }


def _url(path: str) -> str:
    return f"{settings.netnod_api_url.rstrip('/')}/{path.lstrip('/')}"


async def list_zones() -> dict:
    async with httpx.AsyncClient(timeout=_TIMEOUT) as client:
        r = await client.get(_url("/zone/"), headers=_headers())
        r.raise_for_status()
        return r.json()


async def get_zone(zone_name: str) -> dict:
    async with httpx.AsyncClient(timeout=_TIMEOUT) as client:
        r = await client.get(_url(f"/zone/{zone_name}"), headers=_headers())
        r.raise_for_status()
        return r.json()


async def create_zone(data: dict) -> dict:
    async with httpx.AsyncClient(timeout=_TIMEOUT) as client:
        r = await client.post(_url("/zone/"), headers=_headers(), json=data)
        r.raise_for_status()
        return r.json()


async def update_zone(zone_name: str, data: dict) -> dict:
    async with httpx.AsyncClient(timeout=_TIMEOUT) as client:
        r = await client.put(_url(f"/zone/{zone_name}"), headers=_headers(), json=data)
        r.raise_for_status()
        return r.json()


async def delete_zone(zone_name: str) -> bool:
    async with httpx.AsyncClient(timeout=_TIMEOUT) as client:
        r = await client.delete(_url(f"/zone/{zone_name}"), headers=_headers())
        r.raise_for_status()
        return True


async def get_zone_status(zone_name: str) -> dict:
    async with httpx.AsyncClient(timeout=_TIMEOUT) as client:
        r = await client.get(_url(f"/status/{zone_name}"), headers=_headers())
        r.raise_for_status()
        return r.json()

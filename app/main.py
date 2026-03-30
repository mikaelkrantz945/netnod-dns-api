"""Netnod DNS API middleware for HostBill integration."""

from fastapi import Depends, FastAPI, HTTPException
from httpx import HTTPStatusError

from .auth import verify_api_key
from .config import settings
from .models import ZoneCreate, ZoneUpdate
from . import netnod

app = FastAPI(
    title="Netnod DNS API",
    description="Middleware between HostBill and Netnod DNSNODE API for secondary DNS provisioning.",
    version="1.0.0",
)


@app.get("/health")
async def health():
    return {"status": "ok"}


# All zone endpoints require API key auth

@app.get("/zones", dependencies=[Depends(verify_api_key)])
async def list_zones():
    """List all zones from Netnod."""
    try:
        return await netnod.list_zones()
    except HTTPStatusError as e:
        raise HTTPException(e.response.status_code, f"Netnod API error: {e.response.text}")


@app.get("/zones/{zone_name}", dependencies=[Depends(verify_api_key)])
async def get_zone(zone_name: str):
    """Get zone details from Netnod."""
    try:
        zone = await netnod.get_zone(zone_name)
        return zone
    except HTTPStatusError as e:
        raise HTTPException(e.response.status_code, f"Netnod API error: {e.response.text}")


@app.post("/zones", status_code=201, dependencies=[Depends(verify_api_key)])
async def create_zone(zone: ZoneCreate):
    """Create a new zone on Netnod secondary DNS."""
    data = {
        "name": zone.name,
        "masters": [m.model_dump(exclude_none=True) for m in zone.masters],
        "product": zone.product or settings.netnod_product,
    }
    if zone.endcustomer:
        data["endcustomer"] = zone.endcustomer
    try:
        return await netnod.create_zone(data)
    except HTTPStatusError as e:
        raise HTTPException(e.response.status_code, f"Netnod API error: {e.response.text}")


@app.put("/zones/{zone_name}", dependencies=[Depends(verify_api_key)])
async def update_zone(zone_name: str, zone: ZoneUpdate):
    """Update an existing zone on Netnod (masters, product, endcustomer)."""
    data = {}
    if zone.masters is not None:
        data["masters"] = [m.model_dump(exclude_none=True) for m in zone.masters]
    if zone.product is not None:
        data["product"] = zone.product
    if zone.endcustomer is not None:
        data["endcustomer"] = zone.endcustomer
    if not data:
        raise HTTPException(400, "No fields to update")
    try:
        return await netnod.update_zone(zone_name, data)
    except HTTPStatusError as e:
        raise HTTPException(e.response.status_code, f"Netnod API error: {e.response.text}")


@app.delete("/zones/{zone_name}", dependencies=[Depends(verify_api_key)])
async def delete_zone(zone_name: str):
    """Delete a zone from Netnod."""
    try:
        await netnod.delete_zone(zone_name)
        return {"deleted": zone_name}
    except HTTPStatusError as e:
        raise HTTPException(e.response.status_code, f"Netnod API error: {e.response.text}")


@app.get("/zones/{zone_name}/status", dependencies=[Depends(verify_api_key)])
async def zone_status(zone_name: str):
    """Get zone operational status from Netnod."""
    try:
        return await netnod.get_zone_status(zone_name)
    except HTTPStatusError as e:
        raise HTTPException(e.response.status_code, f"Netnod API error: {e.response.text}")


if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host=settings.api_host, port=settings.api_port)

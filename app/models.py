from pydantic import BaseModel


class Master(BaseModel):
    ip: str
    tsig: str = ""


class ZoneCreate(BaseModel):
    name: str
    masters: list[Master]
    product: str = ""
    endcustomer: str = ""


class ZoneUpdate(BaseModel):
    masters: list[Master] | None = None
    product: str | None = None
    endcustomer: str | None = None

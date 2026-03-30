# CLAUDE.md

Middleware API between HostBill and Netnod DNSNODE API for secondary DNS zone provisioning.

## Architecture

```
HostBill → This API (FastAPI) → Netnod DNSNODE API v3
```

HostBill calls this API when customers order/cancel DNS services. This API translates requests to Netnod's `dnsnodeapi.netnod.se/apiv3/`.

## Quick start

```bash
pip install -r requirements.txt
cp .env.example .env
# Edit .env with Netnod token and API key
uvicorn app.main:app --reload
```

## Docker

```bash
docker compose up -d --build
```

## Endpoints

| Method | Path | Description |
|--------|------|-------------|
| GET | /zones | List all zones |
| GET | /zones/{zone} | Get zone details + status |
| POST | /zones | Create zone (name, masters, tsig, product) |
| PUT | /zones/{zone} | Update zone (masters, tsig) |
| DELETE | /zones/{zone} | Delete zone |
| GET | /zones/{zone}/status | Zone operational status |
| GET | /health | Health check |

## Auth

- **Inbound (HostBill → this API):** API key via `X-API-Key` header
- **Outbound (this API → Netnod):** Token via `Authorization: Token <token>`

## Netnod DNSNODE API v3

- Base: `https://dnsnodeapi.netnod.se/apiv3/`
- Auth: `Authorization: Token <token>`
- Zones: secondary DNS provisioning (master IPs + TSIG keys)
- Not for individual DNS records — zone transfers from your master

## Environment variables

- `NETNOD_API_URL` — Netnod API base URL
- `NETNOD_API_TOKEN` — Netnod API token
- `NETNOD_PRODUCT` — Default product type for new zones
- `API_KEY` — API key for HostBill authentication
- `API_HOST` / `API_PORT` — Listen address

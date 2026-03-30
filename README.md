# Netnod DNSNODE — HostBill Provisioning Module + API Middleware

Automated provisioning of secondary DNS zones on [Netnod DNSNODE](https://www.netnod.se/dns/dnsnode) through [HostBill](https://hostbillapp.com/).

## Overview

This project has two components:

1. **HostBill Server Module** (`hostbill-module/`) — A PHP module that integrates directly into HostBill to automate DNS zone lifecycle (create, update, delete) when customers order or cancel DNS services.

2. **API Middleware** (`app/`) — A lightweight FastAPI application that acts as a proxy between HostBill and the Netnod DNSNODE API v3, adding authentication, validation, and a clean REST interface.

### How it works

```
Customer orders DNS → HostBill activates → Module calls API → Netnod provisions zone
Customer cancels    → HostBill terminates → Module calls API → Netnod removes zone
```

Netnod DNSNODE is a **secondary (slave) DNS service**. When a zone is provisioned, Netnod's global anycast infrastructure pulls the zone data via AXFR/IXFR from your master nameserver. Individual DNS records are managed on your primary DNS server — Netnod replicates them automatically.

## HostBill Module

### Installation

1. Copy the `hostbill-module/` folder contents to:
   ```
   includes/modules/Hosting/netnodDns/
   ```
   Your HostBill installation should have:
   ```
   includes/modules/Hosting/netnodDns/
   ├── class.netnodDns.php
   └── appconfig.tpl
   ```

2. In HostBill admin panel, go to **Settings → Apps & Integrations → Server Modules** and activate **Netnod DNS**.

3. Go to **Settings → Servers → Add Server** and select the Netnod DNS module.

4. Fill in the server configuration (see below).

5. Create a DNS product and link it to the Netnod DNS server.

### Server Configuration

All settings are configured centrally on the server — customers only provide the domain name when ordering.

| Field | Description | Example |
|-------|-------------|---------|
| **API URL** | Your API middleware endpoint | `api.yourdomain.com` |
| **API Key** | Authentication key for the API | `your-api-key` |
| **Master IP** | Your authoritative DNS server IP that Netnod pulls zones from | `<ip-to-your-master>` |
| **TSIG Key Name** | TSIG key for authenticated zone transfers (AXFR/IXFR) | `<your-tsig-key-name>.` |
| **End Customer ID** | Your customer identifier at Netnod | `<your-customer-id>` |
| **Netnod Product** | Netnod product type | `premium-b` |
| **NS1–NS7** | Nameserver hostnames (displayed to customers) | `ns1.example.net` |

### Module Actions

| HostBill Action | What happens |
|-----------------|--------------|
| **Create** (order activated) | `POST /zones` — zone is created on Netnod with configured master IP and TSIG key |
| **Terminate** (order cancelled) | `DELETE /zones/{zone}` — zone is removed from Netnod |
| **Change Package** | `PUT /zones/{zone}` — zone config is updated (e.g. master IP change) |
| **Suspend** | No action — zone remains active on Netnod |
| **Unsuspend** | No action |
| **Test Connection** | `GET /health` — verifies API connectivity and shows configured settings |

### Product Setup

Create a product in HostBill linked to the Netnod DNS server. Add one custom field:

| Field Name | Type | Required | Description |
|------------|------|----------|-------------|
| `domain` | Text | Yes | The zone name (e.g. `example.com`) |

This is the only field the customer fills in when ordering.

## API Middleware

The API middleware sits between HostBill and the Netnod DNSNODE API v3. It handles authentication, request translation, and provides a clean REST interface.

### Endpoints

| Method | Path | Description |
|--------|------|-------------|
| `GET` | `/health` | Health check |
| `GET` | `/zones` | List all zones |
| `GET` | `/zones/{zone}` | Get zone details |
| `POST` | `/zones` | Create a new zone |
| `PUT` | `/zones/{zone}` | Update zone configuration |
| `DELETE` | `/zones/{zone}` | Delete a zone |
| `GET` | `/zones/{zone}/status` | Get zone operational status |

### Authentication

- **Inbound** (HostBill → API): `X-API-Key` header
- **Outbound** (API → Netnod): `Authorization: Token <netnod-token>` header

### Setup

```bash
# Install dependencies
pip install -r requirements.txt

# Configure
cp .env.example .env
# Edit .env with your Netnod token and API key

# Run
uvicorn app.main:app --host 0.0.0.0 --port 8000
```

### Docker

```bash
docker compose up -d --build
```

The container exposes port 8000 internally. Use a reverse proxy (nginx, Caddy) with SSL termination in front of it.

### Environment Variables

| Variable | Description | Default |
|----------|-------------|---------|
| `NETNOD_API_URL` | Netnod DNSNODE API base URL | `https://dnsnodeapi.netnod.se/apiv3` |
| `NETNOD_API_TOKEN` | Your Netnod API authentication token | — |
| `NETNOD_PRODUCT` | Default Netnod product for new zones | `anycast` |
| `API_KEY` | API key that HostBill uses to authenticate | — |
| `API_HOST` | Listen address | `0.0.0.0` |
| `API_PORT` | Listen port | `8000` |

### Example: Create a zone

```bash
curl -X POST https://api.example.com/zones \
  -H "X-API-Key: your-api-key" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "example.com",
    "masters": [{"ip": "<ip-to-your-master>", "tsig": "my-tsig-key."}],
    "product": "premium-b",
    "endcustomer": "<your-customer-id>"
  }'
```

### Example: Delete a zone

```bash
curl -X DELETE https://api.example.com/zones/example.com \
  -H "X-API-Key: your-api-key"
```

## Netnod DNSNODE API v3

The upstream Netnod API provides secondary DNS zone provisioning and monitoring:

- **Base URL**: `https://dnsnodeapi.netnod.se/apiv3/`
- **Auth**: Token-based (`Authorization: Token <token>`)
- **Purpose**: Secondary DNS zone provisioning and monitoring
- **Zone transfers**: AXFR/IXFR from your master, optionally secured with TSIG

## Author

Developed by Mikael Krantz — [mikael@no-ack.se](mailto:mikael@no-ack.se)

No Ack Infrastruktur AB — [noackhosting.se](https://noackhosting.se)

## License

MIT

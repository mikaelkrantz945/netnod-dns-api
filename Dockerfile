# syntax=docker/dockerfile:1
# Base image pinned to digest for supply-chain integrity.
# Update digest via: docker pull python:3.12-slim && docker inspect python:3.12-slim --format '{{.RepoDigests}}'
FROM python:3.12-slim@sha256:8fb0542cc4372258fb01337ca07231153b44209d85e7b9cc465f3cdc5ec3b2e7

RUN adduser -D -u 1000 app
WORKDIR /app
COPY --chown=app:app requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY --chown=app:app app/ app/

USER 1000

EXPOSE 8000

CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000"]

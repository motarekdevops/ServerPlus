#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

echo "🚀 Starting ServerPlus..."

if [[ ! -f .env ]]; then
    cp .env.example .env
    echo "Created .env from .env.example"
fi

# Only check the port when the container is not already running.
if [[ -z "$(docker compose ps -q --status running serverplus 2>/dev/null || true)" ]]; then
    if command -v lsof >/dev/null 2>&1 && lsof -ti:8000 >/dev/null 2>&1; then
        echo "❌ Port 8000 is already in use. Stop that process or change the port in docker-compose.yml." >&2
        exit 1
    fi
fi

if [[ "${1:-}" == "--rebuild" ]] || [[ -z "$(docker compose images -q serverplus 2>/dev/null || true)" ]]; then
    echo "🔨 Building image..."
    docker compose build --pull
fi

docker compose up -d

echo "⏳ Waiting for app to be ready..."
ready=0
for _ in $(seq 1 60); do
    if curl -fsS -o /dev/null http://localhost:8000/up 2>/dev/null; then
        ready=1
        break
    fi
    sleep 1
done

if [[ "$ready" -ne 1 ]]; then
    echo "❌ ServerPlus did not become ready in time. Check logs with: docker compose logs" >&2
    exit 1
fi

echo "✅ ServerPlus is ready!"

URL="http://localhost:8000/server-plus-dashboard/login"
if command -v xdg-open >/dev/null 2>&1; then
    xdg-open "$URL" >/dev/null 2>&1 || true
elif command -v open >/dev/null 2>&1; then
    open "$URL" >/dev/null 2>&1 || true
else
    echo "Open your browser at: $URL"
fi

docker compose logs -f

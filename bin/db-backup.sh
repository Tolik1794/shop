#!/usr/bin/env bash
# Dump the production database (custom format) into var/backups/, keeping the 14 newest.
# Used by bin/deploy.sh before migrations and suitable for a scheduled cron job.
# Requires the postgres service to be running.
set -euo pipefail
cd "$(dirname "$0")/.."

ENV_FILE=".env.prod.local"
[ -f "$ENV_FILE" ] || { echo "ERROR: $ENV_FILE missing (copy .env.prod.local.dist)." >&2; exit 1; }

# Load DB credentials (same file compose uses).
set -a; . "./$ENV_FILE"; set +a

COMPOSE="docker compose --env-file $ENV_FILE -f docker-compose.prod.yml"
DIR="./var/backups"
mkdir -p "$DIR"
OUT="$DIR/db_$(date +%Y%m%d_%H%M%S).dump"

$COMPOSE exec -T postgres pg_dump -U "${POSTGRES_USER:-shop}" -Fc "${POSTGRES_DB:-shop}" > "$OUT"
echo "DB backup written: $OUT"

# Retention: keep the 14 most recent dumps.
ls -1t "$DIR"/db_*.dump 2>/dev/null | tail -n +15 | xargs -r rm -f

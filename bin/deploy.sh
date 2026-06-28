#!/usr/bin/env bash
# Deploy / redeploy the production stack on a single VPS (Docker Compose).
# Run from the repo root after pulling the new code:  ./bin/deploy.sh
#
# Steps: build image -> start DB -> backup -> drop stale app/cache volumes ->
# run migrations (repopulates the app volume from the new image) -> start -> health-check.
set -euo pipefail
cd "$(dirname "$0")/.."

ENV_FILE=".env.prod.local"
[ -f "$ENV_FILE" ] || { echo "ERROR: $ENV_FILE missing (copy .env.prod.local.dist and fill it in)." >&2; exit 1; }

COMPOSE="docker compose --env-file $ENV_FILE -f docker-compose.prod.yml"
APP_VOLUME="shop_shop_app"           # <project>_<volume>
CACHE_VOLUME="shop_shop_var_cache"

echo "==> [1/6] Build the new prod images"
$COMPOSE build

echo "==> [2/6] Start the database"
$COMPOSE up -d postgres
until [ "$(docker inspect -f '{{.State.Health.Status}}' shop_postgres 2>/dev/null)" = "healthy" ]; do
  echo "    waiting for postgres..."; sleep 2
done

echo "==> [3/6] Back up the database (pre-migration)"
./bin/db-backup.sh

echo "==> [4/6] Drop stale baked volumes so new code/assets are used"
# Named volumes are only auto-populated while empty; remove the app + cache volumes
# (containers must be gone first to release them). DB/log/redis volumes are kept.
$COMPOSE rm -sf php nginx cron
docker volume rm "$APP_VOLUME" "$CACHE_VOLUME" 2>/dev/null || true

echo "==> [5/6] Run database migrations (repopulates the app volume from the new image)"
$COMPOSE run --rm --entrypoint php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "==> [6/6] Start the stack and health-check"
$COMPOSE up -d
PORT="$(grep -E '^SHOP_HTTP_PORT=' "$ENV_FILE" | cut -d= -f2 | tr -d '\"' )"
PORT="${PORT:-80}"
for _ in $(seq 1 20); do
  if curl -fsS "http://127.0.0.1:${PORT}/health" >/dev/null 2>&1; then
    echo "    healthy ✔  deploy complete"
    exit 0
  fi
  echo "    waiting for app..."; sleep 2
done
echo "ERROR: app did not become healthy. Roll back by restoring the newest dump in var/backups/." >&2
exit 1

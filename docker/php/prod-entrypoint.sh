#!/bin/sh
set -e

# Ensure writable runtime dirs exist (var/cache and var/log are mounted volumes).
mkdir -p var/cache var/log

# Publish bundle web assets and warm the cache for the deployed code using the
# real runtime environment (the image is built with --no-scripts, so these run
# here where APP_SECRET and DATABASE_URL are available).
php bin/console assets:install public --no-interaction
php bin/console cache:warmup --env=prod --no-debug

chown -R www-data:www-data var

exec "$@"

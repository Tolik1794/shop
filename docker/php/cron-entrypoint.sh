#!/bin/sh
set -e

cd /var/www/shop
mkdir -p var/cache var/log /etc/crontabs

# Warm the cache once so the first scheduled run is not slow (APP_SECRET / DATABASE_URL
# are available in the container environment here).
php bin/console cache:warmup --env=prod --no-debug

# busybox crond runs jobs with a minimal environment, so persist the container's runtime
# env as crontab env-lines ahead of the schedule. Values are taken literally to
# end-of-line, so no shell quoting is required.
{ \
    printenv | grep -E '^(APP_|DATABASE_URL|REDIS_URL|MAILER_DSN|SENTRY_|CROWDIN_|LOCO_|LOKALISE_|TRUSTED_|PATH=)' || true; \
    echo; \
    cat /etc/cron/schedule; \
} > /etc/crontabs/root

exec crond -f -l 8 -c /etc/crontabs

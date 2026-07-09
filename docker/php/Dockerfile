# syntax=docker/dockerfile:1

# ---- base: shared runtime + PHP extensions (no xdebug) ----
FROM php:8.4-fpm-alpine AS base

COPY --from=ghcr.io/symfony-cli/symfony-cli:latest /usr/local/bin/symfony /usr/local/bin/symfony

RUN apk add --no-cache \
        bash \
        git \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        nodejs \
        npm \
        postgresql-dev \
        unzip \
        yarn \
        zip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        opcache \
        pdo_pgsql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN { \
        echo "memory_limit=512M"; \
        echo "date.timezone=Europe/Kiev"; \
    } > "$PHP_INI_DIR/conf.d/shop.ini"

WORKDIR /var/www/shop

# ---- prod: baked code, production php.ini, opcache, no xdebug ----
FROM base AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo "opcache.enable=1"; \
        echo "opcache.enable_cli=0"; \
        echo "opcache.validate_timestamps=0"; \
        echo "opcache.max_accelerated_files=20000"; \
        echo "opcache.memory_consumption=256"; \
        echo "opcache.interned_strings_buffer=16"; \
    } > "$PHP_INI_DIR/conf.d/opcache-prod.ini"

COPY . /var/www/shop

# Minimal base .env so Symfony Dotenv has a file to boot from; REAL secrets are
# injected as container env vars (docker-compose.prod.yml env_file) and take
# precedence over these defaults.
RUN --mount=type=cache,target=/tmp/composer-cache \
    --mount=type=cache,target=/usr/local/share/.cache/yarn \
    printf 'APP_ENV=prod\nAPP_DEBUG=0\n' > /var/www/shop/.env \
    && COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --optimize-autoloader --no-scripts --no-interaction --no-progress \
    && yarn install --frozen-lockfile --cache-folder /usr/local/share/.cache/yarn \
    && yarn build \
    && rm -rf node_modules \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

COPY docker/php/prod-entrypoint.sh /usr/local/bin/prod-entrypoint.sh
COPY docker/php/cron-entrypoint.sh /usr/local/bin/cron-entrypoint.sh
RUN chmod +x /usr/local/bin/prod-entrypoint.sh /usr/local/bin/cron-entrypoint.sh

ENTRYPOINT ["prod-entrypoint.sh"]
CMD ["php-fpm"]

# ---- dev: xdebug + development php.ini (default target for docker-compose.yml) ----
FROM base AS dev

RUN apk add --no-cache --virtual .xdebug-deps $PHPIZE_DEPS linux-headers \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && apk del .xdebug-deps

RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && { \
        echo "opcache.enable=1"; \
        echo "opcache.enable_cli=1"; \
    } > "$PHP_INI_DIR/conf.d/opcache-dev.ini"

COPY docker/php/xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini

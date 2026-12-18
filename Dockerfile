# NEXORA Store — one image, one process, Postgres at runtime.
#
# Built for Render's free Docker web service (and any other Docker host): the
# storefront is compiled in a node stage, PHP dependencies in a composer stage,
# and the runtime image is php:8.4-cli with pdo_pgsql. Nothing here needs a
# persistent disk; uploads to storage/app/public live only as long as the
# container does (the demo catalogue's photos are committed under public/demo).
#
# syntax=docker/dockerfile:1

# ---- 1. the React dashboard + storefront, compiled into public/app -------
FROM node:20-alpine AS storefront
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./frontend/
RUN cd frontend && npm ci
COPY frontend ./frontend
# vite.config.ts writes to ../public/app, so this lands at /build/public/app
RUN cd frontend && npm run build

# ---- 2. PHP dependencies ------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction

# ---- 3. runtime ---------------------------------------------------------
FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libsqlite3-dev \
    && docker-php-ext-install pdo_pgsql pdo_sqlite bcmath \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY --from=vendor /app /var/www/html
COPY --from=storefront /build/public/app ./public/app

COPY docker/start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# The host sets PORT; the app has no other opinion about it.
#
# Two workers by default: the smallest free container (0.25 vCPU / 256 MB) runs
# out of memory with eight. Raise PHP_CLI_SERVER_WORKERS in the host's env if the
# instance is bigger. pdo_sqlite is in the image so the same image can run the
# demo instance on a local SQLite file when the host cannot reach Postgres.
ENV PORT=8080 \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_CLI_SERVER_WORKERS=2

EXPOSE 8080

CMD ["/usr/local/bin/start.sh"]

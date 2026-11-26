# syntax=docker/dockerfile:1
# Image unique de l'application : serveur web (FrankenPHP = Caddy + PHP, HTTPS automatique),
# worker de files d'attente (Horizon) et planificateur. Le rôle est choisi par CONTAINER_ROLE.

ARG PHP_IMAGE=dunglas/frankenphp:1-php8.3-alpine

# --- Base PHP ------------------------------------------------------------------------------
FROM ${PHP_IMAGE} AS base
RUN install-php-extensions pdo_pgsql pgsql redis intl zip gd pcntl bcmath opcache exif \
    && apk add --no-cache postgresql16-client libcap curl \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-atelier.ini"
WORKDIR /app

# --- Dépendances PHP --------------------------------------------------------------------------
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# --- Assets (Vite) ---------------------------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app/vendor ./vendor
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- Image finale ---------------------------------------------------------------------------
FROM base AS app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/atelier-entrypoint

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && addgroup -g 1000 atelier && adduser -D -u 1000 -G atelier atelier \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && chown -R atelier:atelier /data /config storage bootstrap/cache \
    && chmod +x /usr/local/bin/atelier-entrypoint

USER atelier
ENV CONTAINER_ROLE=app
EXPOSE 80 443 443/udp
ENTRYPOINT ["atelier-entrypoint"]

# syntax=docker/dockerfile:1
# Un seul Dockerfile a etages (ADR 0010) : base, dev, prod. Versions epinglees par tag complet.
# PHP 8.5 et non 8.6 (sorti le 2026-12-17) : l'image 8.6 n'a pas pecl, donc pas de pilote de couverture (pcov).
# Le serveur HTTP (FrankenPHP, mode classique) et le futur serveur WebSocket partagent cette image ;
# le spike JB-002 pourra imposer une seconde cible, a noter dans l'ADR 0010.
ARG FRANKENPHP_VERSION=1.14.2
ARG PHP_VERSION=8.5.14
ARG COMPOSER_VERSION=2.11.4

FROM composer:${COMPOSER_VERSION} AS composer

# ---------------------------------------------------------------- base
FROM dunglas/frankenphp:${FRANKENPHP_VERSION}-php${PHP_VERSION}-bookworm AS base
ARG UID=1000
ARG GID=1000
WORKDIR /app

RUN install-php-extensions pdo_pgsql intl opcache zip pcntl

# Utilisateur non-root, avec l'UID de l'hote : les fichiers crees dans le conteneur
# (vendor, migrations, caches) appartiennent a l'utilisateur de la machine.
RUN groupadd --gid "${GID}" app \
    && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash app \
    && mkdir -p /data/caddy /config/caddy /app/var \
    && chown -R app:app /data /config /app

ENV SERVER_NAME=:8000 \
    APP_ENV=prod
COPY docker/php/Caddyfile /etc/caddy/Caddyfile
EXPOSE 8000
USER app

# ---------------------------------------------------------------- dev
FROM base AS dev
USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pcov
COPY --from=composer /usr/bin/composer /usr/bin/composer
RUN mkdir -p /home/app/.composer/cache && chown -R app:app /home/app/.composer
COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/zz-app.ini
ENV APP_ENV=dev \
    COMPOSER_HOME=/home/app/.composer
USER app

# ---------------------------------------------------------------- prod
FROM base AS prod
COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/zz-app.ini
ENV APP_ENV=prod
COPY --chown=app:app composer.json composer.lock symfony.lock ./
RUN --mount=type=bind,from=composer,source=/usr/bin/composer,target=/usr/bin/composer \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress
COPY --chown=app:app . .
RUN --mount=type=bind,from=composer,source=/usr/bin/composer,target=/usr/bin/composer \
    composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console cache:warmup

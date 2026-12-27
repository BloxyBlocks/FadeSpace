# syntax=docker/dockerfile:1.7

# ---------- base: PHP-FPM 8.4 con extensiones de Laravel ----------
FROM php:8.4-fpm-bookworm AS base

ARG APP_UID=1000
ARG APP_GID=1000

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl \
        git \
        libev-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl opcache pcntl pdo_mysql zip \
    && pecl install redis ev \
    && docker-php-ext-enable redis ev \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# ---------- assets: compilación Vite con Node 24 ----------
FROM node:24-bookworm-slim AS assets

WORKDIR /app

COPY backend/package.json backend/package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY backend/ ./
RUN npm run build

# ---------- development: stack local de compose.yaml ----------
FROM base AS development

COPY infra/docker/php/php.ini /usr/local/etc/php/conf.d/99-fadespace.ini
COPY infra/docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-fadespace.conf

COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

COPY backend/ ./
RUN composer dump-autoload --optimize --no-interaction \
    && mkdir -p storage/logs storage/framework/{cache,sessions,views} bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

USER www-data

# ---------- production: staging/producción sin dependencias de desarrollo ----------
FROM base AS production

COPY infra/docker/php/php.prod.ini /usr/local/etc/php/conf.d/99-fadespace.ini
COPY infra/docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-fadespace.conf

COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

COPY backend/ ./
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && mkdir -p storage/logs storage/framework/{cache,sessions,views} bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public/build \
    && chmod -R ug+rwX storage bootstrap/cache \
    && rm -rf tests node_modules .phpunit.cache test-results .lighthouseci

USER www-data

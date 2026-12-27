# syntax=docker/dockerfile:1
# composer.lock currently requires PHP >= 8.4.1 (lcobucci/jwt).
FROM php:8.4-fpm-bookworm AS php-extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
        libicu-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd intl pdo_mysql pcntl zip opcache \
    && pecl install redis-6.2.0 \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/pear /var/lib/apt/lists/*

FROM php:8.4-fpm-bookworm AS php-runtime
RUN apt-get update && apt-get install -y --no-install-recommends \
        libfreetype6 libjpeg62-turbo libpng16-16 libwebp7 libicu72 libzip4 \
    && rm -rf /var/lib/apt/lists/*
COPY --from=php-extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-extensions /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
WORKDIR /var/www/html

FROM composer:2 AS composer-bin
FROM php-runtime AS dependencies
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
# Install from the lockfile on the actual PHP platform. Source changes
# do not invalidate this dependency layer.
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction --no-scripts \
    && composer check-platform-reqs --no-dev

FROM node:22-bookworm-slim AS assets
WORKDIR /var/www/html
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# Tailwind's app.css explicitly scans Laravel pagination Blade views.
COPY --from=dependencies /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views/ ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/
# All VITE_* values are public and embedded at build time. Never pass secrets.
ARG VITE_APP_NAME=JobPortal
ARG VITE_REVERB_APP_KEY=
ARG VITE_REVERB_HOST=
ARG VITE_REVERB_PORT=
ARG VITE_REVERB_SCHEME=
RUN npm run build && test -s public/build/manifest.json

FROM php-runtime AS app
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
RUN groupadd --gid 10001 jobportal \
    && useradd --uid 10001 --gid 10001 --create-home --shell /usr/sbin/nologin jobportal
COPY artisan composer.json composer.lock ./
COPY app/ ./app/
COPY bootstrap/ ./bootstrap/
COPY config/ ./config/
COPY database/ ./database/
COPY lang/ ./lang/
COPY public/ ./public/
COPY resources/views/ ./resources/views/
COPY routes/ ./routes/
COPY --from=dependencies /var/www/html/vendor/ ./vendor/
COPY --from=assets /var/www/html/public/build/ ./public/build/
# Only runtime directories are writable. Private CVs/reports are never
# linked into the web root. A fresh named volume can inherit these modes.
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/framework/testing \
        storage/logs bootstrap/cache \
    && ln -s ../storage/app/public public/storage \
    && chown -R jobportal:jobportal storage bootstrap/cache \
    && chmod -R u+rwX,go-rwx storage bootstrap/cache \
    && chmod 0755 storage storage/app storage/app/public

USER 10001:10001
# Generate only package metadata; never cache environment-dependent config
# or run migrations during a build.
RUN php artisan package:discover --ansi && php-fpm -t
EXPOSE 9000
# FastCGI is internal only; never publish port 9000 on the host.
# The same image can run FPM, Horizon, Reverb, or the scheduler.
CMD ["php-fpm", "-F"]

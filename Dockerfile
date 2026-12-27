# syntax=docker/dockerfile:1

# Build frontend assets
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# Application image
FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        git \
        unzip \
        libsqlite3-dev \
        libzip-dev \
        libicu-dev \
        libonig-dev \
        supervisor \
    && docker-php-ext-install pdo pdo_sqlite zip intl mbstring pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress \
    && mkdir -p database storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && touch database/database.sqlite \
    && useradd --uid 1000 --create-home --shell /usr/sbin/nologin serverplus \
    && chown -R serverplus:serverplus /var/www/html

COPY docker-entrypoint.sh /usr/local/bin/
COPY docker/supervisord.conf /etc/supervisor/conf.d/serverplus.conf
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

USER serverplus

EXPOSE 8000

ENTRYPOINT ["docker-entrypoint.sh"]

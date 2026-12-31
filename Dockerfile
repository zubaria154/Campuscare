FROM php:8.3-fpm-bookworm AS api
RUN apt-get update && apt-get install -y --no-install-recommends unzip libonig-dev libxml2-dev libsqlite3-dev libcurl4-openssl-dev && docker-php-ext-install -j2 pdo_mysql && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN mkdir -p storage/framework/sessions storage/logs storage/app/private storage/framework/views storage/framework/cache/data bootstrap/cache && COMPOSER_ALLOW_SUPERUSER=1 composer install --prefer-dist --no-interaction --no-progress && chown -R www-data:www-data storage bootstrap/cache

FROM nginx:alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf

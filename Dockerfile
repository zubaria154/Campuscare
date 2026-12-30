FROM node:22-alpine AS client
WORKDIR /web
COPY frontend/ .
RUN npm ci --no-audit --no-fund && npm run lint && npm run build

FROM node:22-alpine AS reference
WORKDIR /reference
COPY docs/ui/package*.json ./
RUN npm ci --no-audit --no-fund
COPY docs/ui/index.html docs/ui/init.js ./site/
COPY docs/openapi.yaml ./site/openapi.yaml
RUN node -e "require('@apidevtools/swagger-parser').validate('site/openapi.yaml').then(()=>console.log('API schema validated')).catch(e=>{console.error(e);process.exit(1)})" && cp node_modules/swagger-ui-dist/swagger-ui-bundle.js node_modules/swagger-ui-dist/swagger-ui.css node_modules/swagger-ui-dist/LICENSE ./site/

FROM php:8.3-fpm AS api
RUN apt-get update && apt-get install -y --no-install-recommends unzip libonig-dev libxml2-dev libsqlite3-dev libcurl4-openssl-dev && docker-php-ext-install -j2 pdo_mysql && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
RUN echo "upload_max_filesize=6M" > /usr/local/etc/php/conf.d/campus-uploads.ini
COPY . .
RUN mkdir -p storage/framework/sessions storage/logs storage/app/private storage/framework/views storage/framework/cache/data bootstrap/cache && COMPOSER_ALLOW_SUPERUSER=1 composer install --prefer-dist --no-interaction --no-progress && chown -R www-data:www-data storage bootstrap/cache

FROM nginx:alpine AS web
RUN mkdir -p /etc/nginx/campus
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=client /web/dist /usr/share/nginx/html

COPY --from=reference /reference/site/ /usr/share/nginx/html/api-docs/

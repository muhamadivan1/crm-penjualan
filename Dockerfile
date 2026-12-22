# syntax=docker/dockerfile:1
# Image produksi: PHP-FPM 8.3 + Nginx dalam satu container (dijalankan supervisord).

# ---------- 1. Dependensi PHP ----------
FROM composer:2 AS vendor
# Default "--no-dev" untuk produksi. docker-compose.yml mengosongkannya agar
# seeder data contoh (butuh Faker) bisa dijalankan saat mencoba aplikasi.
ARG COMPOSER_FLAGS="--no-dev"
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install $COMPOSER_FLAGS --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize $COMPOSER_FLAGS

# ---------- 2. Build aset frontend ----------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

# ---------- 3. Runtime ----------
FROM php:8.3-fpm-alpine
RUN apk add --no-cache nginx supervisor icu-libs libzip \
    && apk add --no-cache --virtual .build icu-dev libzip-dev \
    && docker-php-ext-install pdo_mysql intl zip opcache \
    && apk del .build
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]

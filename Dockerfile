FROM node:22-alpine AS frontend
WORKDIR /app
COPY frontend/package*.json ./
RUN npm install --legacy-peer-deps
COPY frontend/ .
RUN npm run build

FROM php:8.2-fpm
WORKDIR /var/www
RUN apt-get update && apt-get install -y git curl zip unzip libpng-dev libonig-dev libxml2-dev libpq-dev libsqlite3-dev libzip-dev \
 && docker-php-ext-install pdo pdo_mysql pdo_pgsql pdo_sqlite zip gd mbstring exif pcntl bcmath
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY backend/ .
COPY --from=frontend /app/dist/ ./public/
RUN cp .env.example .env 2>/dev/null || true && \
 mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs && \
 chmod -R 777 bootstrap/cache storage && \
 touch database/database.sqlite 2>/dev/null || true
RUN composer install --no-dev --optimize-autoloader
EXPOSE 8080
CMD if [ -n "$APP_KEY" ]; then grep -v "^APP_KEY=" .env > .env.tmp && echo "APP_KEY=${APP_KEY}" >> .env.tmp && mv .env.tmp .env; fi && php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=$PORT


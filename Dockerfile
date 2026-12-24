# syntax=docker/dockerfile:1
# TestManagement chạy bằng Docker (docs/INSTALL-DOCKER.md). Dùng qua compose.yaml: docker compose up -d --build

FROM php:8.4-apache-trixie AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd intl opcache \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/server-name.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/testmanagement.ini
WORKDIR /var/www/html

# Thư viện PHP rồi giao diện: vite gọi php artisan để sinh route nên cần cả PHP lẫn Node
FROM base AS build
COPY --from=node:24-trixie-slim /usr/local /usr/local
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist
COPY package.json package-lock.json .npmrc* ./
RUN npm ci --no-audit --no-fund --loglevel=error
COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" npm run build --silent \
    && rm -rf node_modules bootstrap/cache/config.php

FROM base
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html
# .env nằm ở volume config để còn nguyên khi dựng lại image
# Thư mục gốc của image php để quyền 1777: Linux chặn Apache đi theo lối tắt .env ở đó, app tưởng chưa có .env và ghi đè
RUN mkdir -p /config /secrets \
    && ln -sf /config/.env /var/www/html/.env \
    && chown -h www-data:www-data /var/www/html/.env && chmod 755 /var/www/html \
    && chmod +x docker/entrypoint.sh
ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["web"]

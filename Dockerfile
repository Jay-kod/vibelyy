FROM node:20-alpine AS app-build

WORKDIR /app

COPY app/package*.json ./
RUN npm ci --legacy-peer-deps

COPY app .
ARG VITE_API_BASE_URL=/api/v1
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL
RUN npm run build

FROM node:20-alpine AS admin-build

WORKDIR /api

COPY api/package*.json ./
RUN npm ci --legacy-peer-deps

COPY api/vite.config.js ./
COPY api/resources ./resources
COPY api/public ./public
RUN npm run build

FROM composer:2.8 AS composer

WORKDIR /app

COPY api .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --ignore-platform-req=ext-intl --no-scripts \
    && composer dump-autoload --no-dev --classmap-authoritative --no-scripts

FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo_mysql intl mbstring bcmath zip gd \
    && for module in mpm_event mpm_worker; do if [ -e "/etc/apache2/mods-enabled/${module}.load" ]; then a2dismod "$module"; fi; done \
    && a2enmod mpm_prefork rewrite headers \
    && apache2ctl configtest \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n\tAllowOverride All\n\tRequire all granted\n</Directory>\n' > /etc/apache2/conf-available/pikit-laravel.conf \
    && a2enconf pikit-laravel

WORKDIR /var/www/html

COPY --from=composer /app /var/www/html
COPY --from=app-build /app/dist /var/www/html/public
COPY --from=admin-build /api/public/build /var/www/html/public/build
RUN rm -f /var/www/html/public/hot
COPY docker/start.sh /usr/local/bin/start.sh

RUN rm -f bootstrap/cache/*.php \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && chmod +x /usr/local/bin/start.sh

EXPOSE 8080

CMD ["/usr/local/bin/start.sh"]

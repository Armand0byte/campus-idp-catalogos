FROM node:22-alpine AS frontend
WORKDIR /build
COPY frontend/package*.json ./
RUN npm ci --no-audit
COPY frontend/ ./
ENV VITE_USE_MOCKS=false VITE_USE_CUENTA_MOCKS=false
RUN npm run build \
    && printf '%s\n' '{"apiBaseUrl":"/api/v1","envMode":"CLUSTER","appName":"Campus IdP"}' > dist/config.json

FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache libpq libsodium fcgi unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libsodium-dev \
    && docker-php-ext-install pdo_pgsql \
    && (php -m | grep -qx sodium || docker-php-ext-install sodium) \
    && apk del .build-deps
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
ENV APP_ENV=production APP_DEBUG=false
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-autoloader --no-scripts
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-scripts \
    && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/cluster/health.sh /usr/local/bin/campus-health
RUN chmod +x /usr/local/bin/campus-health
HEALTHCHECK --interval=5s --timeout=4s --start-period=15s CMD ["campus-health"]

FROM nginx:1.28-alpine AS gateway
COPY deploy/cluster/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend /build/dist/ /usr/share/nginx/html/

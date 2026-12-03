# Production image: FrankenPHP (Caddy + PHP 8.4) serving on :8080.
# Deploy with Coolify (docker-compose.yml, docs/coolify.md) or on its own:
#   docker build -t adserver . && docker run --env-file .env -p 8080:8080 adserver

FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

FROM dunglas/frankenphp:1-php8.4-bookworm
RUN install-php-extensions pdo_mysql redis intl zip gd bcmath opcache pcntl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV SERVER_NAME=:8080 \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    COMPOSER_ALLOW_SUPERUSER=1
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php=Off\nupload_max_filesize=110M\npost_max_size=110M\nmemory_limit=256M\nopcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/app.ini"

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN rm -f .env && composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && php artisan package:discover \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public \
 # public/storage -> the storage volume (made here: /app/public is not writable by the app user)
 && ln -sfn /app/storage/app/public /app/public/storage \
 && useradd --system --uid 10001 app \
 && chown -R app:app storage bootstrap/cache /data /config

USER app
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=3s CMD curl -fsS http://127.0.0.1:8080/up || exit 1
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["app"]

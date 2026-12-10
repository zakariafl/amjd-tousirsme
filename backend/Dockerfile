# Local development only: do not expose PHP's built-in server to the Internet.
# Composer's image includes its own dependency installation tools.
FROM composer:2 AS dependencies
WORKDIR /work
COPY composer.* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

FROM php:8.4-cli-bookworm
RUN docker-php-ext-install pdo_mysql
WORKDIR /app/backend
# Dependencies are kept OUTSIDE the development bind mount (./backend:/app/backend:ro).
COPY --from=dependencies /work/vendor /opt/amjd-vendor
COPY . .
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]

# IS-803 · Tema 4.1 · Luis Figueroa
# Laboratory image of the Laravel API. Two stages: the first one resolves the
# Composer dependencies, the second one is the runtime image that is shipped.

# ---------- Stage 1: dependencies ----------
# Official Composer image. Only composer.json and composer.lock are copied, so
# this layer is reused while the dependencies do not change.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# --no-dev: PHPUnit, Pail and other development tools stay out of the image.
# --no-scripts / --no-autoloader: the application code is not here yet; the
# autoloader is generated in the runtime stage, once the code is copied.
# ext-sockets is installed in the runtime stage, not in this one.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
        --no-interaction --no-progress --ignore-platform-req=ext-sockets

# ---------- Stage 2: runtime ----------
# PHP 8.4 CLI on Debian. The guide suggests php:8.3-cli, but composer.lock
# resolves Symfony 8 components (required by Laravel 13), which need
# PHP >= 8.4.1; with 8.3 "composer dump-autoload" fails the platform check.
FROM php:8.4-cli

# PHP extensions the project needs:
#   sockets   -> php-amqplib (RabbitMQ, topics 3.1 and 3.2)
#   pdo_pgsql -> PostgreSQL (topics 4.3 and 4.4)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install sockets pdo_pgsql \
    && apt-get purge -y --auto-remove \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies from stage 1, then the code (.dockerignore keeps .env, keys,
# vendor/, logs and tests out of the build context).
COPY --from=vendor /app/vendor ./vendor
COPY . .

# Optimized autoloader + package discovery, now that the code is present.
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache

# The process does not run as root.
USER www-data

# Port of the laboratory server inside the container. The host port is chosen
# at "docker run -p <host>:8000", so several containers can coexist.
EXPOSE 8000

# Docker marks the container unhealthy if /api/health stops answering.
HEALTHCHECK --interval=10s --timeout=3s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8000/api/health") ? 0 : 1);'

# Configuration (APP_KEY, INSTANCE_ID, DB_*) is NOT baked into the image: it
# is provided at runtime with --env-file .env.docker and -e.
# "artisan serve" is a LABORATORY server only; production needs PHP-FPM behind
# NGINX or an application server such as FrankenPHP or Octane.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip bcmath \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && chmod +x docker/start.sh \
    && chmod -R ug+rwx storage bootstrap/cache

# Varios procesos para el servidor integrado de PHP
ENV PHP_CLI_SERVER_WORKERS=4
EXPOSE 8080

CMD ["sh", "docker/start.sh"]

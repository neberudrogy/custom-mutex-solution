FROM php:8.6-cli-alpine

RUN apk add --no-cache libpq oniguruma unzip \
    && apk add --no-cache --virtual .build-deps libpq-dev oniguruma-dev \
    && docker-php-ext-install -j"$(nproc)" mbstring pcntl pdo_pgsql \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize

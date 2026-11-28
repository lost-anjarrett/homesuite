# Dev image: FrankenPHP (Caddy + PHP 8.4) serving /app/public
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions \
        pdo_mysql \
        intl \
        zip \
        opcache \
        apcu \
        xdebug

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Plain HTTP on port 80 inside the container (mapped to localhost:8000)
ENV SERVER_NAME=":80" \
    XDEBUG_MODE=off

WORKDIR /app

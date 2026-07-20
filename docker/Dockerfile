FROM php:8.3-cli-alpine

RUN apk add --no-cache \
        git unzip libpq-dev icu-dev openssl-dev curl-dev brotli-dev \
        linux-headers c-ares-dev $PHPIZE_DEPS \
    && docker-php-ext-install pdo_pgsql intl sockets bcmath pcntl \
    && pecl install swoole --with-openssl --enable-swoole-curl --enable-brotli \
    && docker-php-ext-enable swoole \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

EXPOSE 8000

CMD ["php", "artisan", "octane:start", "--server=swoole", "--host=0.0.0.0", "--port=8000", "--workers=auto"]

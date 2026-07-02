FROM php:8.3-cli-alpine

RUN apk add --no-cache rabbitmq-c-dev $PHPIZE_DEPS \
    && pecl install amqp redis \
    && docker-php-ext-enable amqp redis

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --optimize-autoloader --no-interaction

COPY . .

# Это не HTTP-сервис — это долгоживущий процесс-консьюмер,
# поэтому никакого web-сервера, просто запуск воркера.
CMD ["php", "bin/consume.php"]

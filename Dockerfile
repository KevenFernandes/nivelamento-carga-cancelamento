FROM php:8.4-fpm-alpine

# Dependências de sistema para PostgreSQL e sockets AMQP
RUN apk add --no-cache \
    postgresql-dev \
    linux-headers \
    $PHPIZE_DEPS

# Compila e habilita as extensões exigidas pelo PDO PostgreSQL e php-amqplib
RUN docker-php-ext-install pdo_pgsql sockets

# Copia o binário oficial do Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
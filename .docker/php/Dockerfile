FROM php:8.4-fpm-alpine

# Documentations
# https://hub.docker.com/_/php
# https://hub.docker.com/_/composer

# Dependencies pour compilation
RUN apk update && apk add --no-cache \
    autoconf \
    automake \
    m4 \
    git \
    gcc \
    make \
    libtool \
    musl-dev \
    pkgconfig

# PHP Core Extensions
RUN apk add --no-cache \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd zip pcntl

# PECL extensions
RUN pecl install redis \
    && docker-php-ext-enable redis

# PHP PostgreSQL extensions (install, not enable)
# RUN docker-php-ext-install pdo_pgsql
RUN apk add --no-cache postgresql-dev libpq-dev \
    && docker-php-ext-install pdo_pgsql

# PHP Core Extensions
RUN apk update && apk add --no-cache\
		freetype-dev \
		libjpeg-turbo-dev \
		libpng-dev \
        libzip-dev \
	&& docker-php-ext-configure gd --with-freetype --with-jpeg \
	&& docker-php-ext-install -j$(nproc) gd bcmath

# PHP dependencies manager
COPY --from=composer:lts /usr/bin/composer /usr/bin/composer

RUN adduser -D -s /bin/sh user \
    && addgroup user root

USER user

EXPOSE 9000

CMD ["php-fpm"]

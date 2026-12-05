FROM php:8.4-fpm-alpine

# Documentations
# https://hub.docker.com/_/php
# https://hub.docker.com/_/composer

# Install system dependencies & PHP extensions in one layer
RUN apk add --no-cache \
        autoconf \
        automake \
        m4 \
        git \
        gcc \
        make \
        libtool \
        musl-dev \
        pkgconfig \
        freetype-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libzip-dev \
        postgresql-dev \
        libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        gd \
        zip \
        pcntl \
        bcmath \
        pdo_pgsql \
    && pecl install redis \
    && docker-php-ext-enable \
       redis \
       bcmath

# Install Composer
COPY --from=composer:lts /usr/bin/composer /usr/bin/composer

RUN apk add --no-cache postgresql18-client

# Create non-root user
RUN adduser -D -s /bin/sh user && addgroup user root

USER user

EXPOSE 9000
CMD ["php-fpm"]

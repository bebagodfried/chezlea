FROM php:8.4-fpm

# install packages
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpq-dev \
    unzip \
    zip

# install php extensions
RUN docker-php-ext-install pdo_pgsql pgsql

# install composer
COPY --from=composer:lts /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# RUN chown -R www-data:www-data storage bootstrap/cache
# RUN chmod -R 775 /var/www/storage /var/www/bootstrap/cache

CMD ["php-fpm"]
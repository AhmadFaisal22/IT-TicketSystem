FROM php:8.4-fpm-alpine

# PHP 8.4 Alpine already includes mbstring and OPcache.
RUN apk add --no-cache libpq libzip libpng freetype libjpeg-turbo icu-libs \
    && apk add --no-cache --virtual .build-deps \
        postgresql-dev libzip-dev libpng-dev freetype-dev libjpeg-turbo-dev \
        icu-dev linux-headers $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql pgsql zip bcmath pcntl gd intl \
    && apk del .build-deps

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PHP production settings
RUN echo "opcache.enable=1" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.memory_consumption=128" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "upload_max_filesize=20M" >> /usr/local/etc/php/conf.d/uploads.ini \
    && echo "post_max_size=22M" >> /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/backend

# Copy backend source and install dependencies
COPY it-helpdesk-backend/ .
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
    && composer check-platform-reqs --no-dev

# Set permissions Laravel needs
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

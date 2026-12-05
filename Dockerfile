FROM php:8.2-fpm

RUN apt-get update && apt-get install -y \
    zip unzip git curl libpng-dev libonig-dev libxml2-dev libmagickwand-dev \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd \
    && pecl install imagick && docker-php-ext-enable imagick

# Imagick dipakai ImageCompressor untuk foto HP beresolusi besar (GD kehabisan memori untuk foto 48 MP).
# Batas unggah foto 15 MB per file, lihat docker/php/uploads.ini.
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY . .

RUN composer install

CMD ["php-fpm"]

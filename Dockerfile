FROM php:8.2-cli

RUN apt-get update && apt-get install -y \
    unzip \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libicu-dev \
    zip \
    libzip-dev \
    && docker-php-ext-install pdo pdo_mysql mbstring exif pcntl bcmath gd zip intl

# Instalacija Xdebug-a
RUN pecl install xdebug \
    && docker-php-ext-enable xdebug

# Konfiguracija Xdebug-a
# COPY ./docker/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini
# Kopiraj php.ini u container
 COPY ./docker/php.ini /usr/local/etc/php/conf.d/custom.ini
# RUN echo "upload_max_filesize = 200M\npost_max_size = 200M\nmax_execution_time = 300\nmemory_limit = 512M" \
#     > /usr/local/etc/php/conf.d/uploads.ini

RUN apt-get update && apt-get install -y curl \
    && curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs
    
# Instalacija Composera
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

EXPOSE 8001

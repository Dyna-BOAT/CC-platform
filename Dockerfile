FROM php:8.2-fpm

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
    && docker-php-ext-install pdo pdo_mysql mbstring exif pcntl bcmath gd zip intl

# Instalacija Xdebug-a (opciono — preporuka za produkciju: isključiti)
# RUN pecl install xdebug \
#     && docker-php-ext-enable xdebug

# Kopiraj php.ini
COPY ./docker/php.ini /usr/local/etc/php/conf.d/custom.ini

# Node.js
RUN

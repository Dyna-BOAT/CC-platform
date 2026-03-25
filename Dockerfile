FROM php:8.2-fpm

# Instalacija ekstenzija
RUN apt-get update && apt-get install -y \
    unzip git curl \
    gnupg2 apt-transport-https ca-certificates \
    libpng-dev libonig-dev libxml2-dev libzip-dev libicu-dev zip \
    unixodbc-dev \
    && docker-php-ext-install pdo pdo_mysql mbstring exif pcntl bcmath gd zip intl \
    && rm -rf /var/lib/apt/lists/*

# Microsoft ODBC driver + PHP sqlsrv extensions
RUN set -eux; \
    . /etc/os-release; \
    echo "Detected OS: ${ID} ${VERSION_ID} (${VERSION_CODENAME})"; \
    curl -sSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor > /usr/share/keyrings/microsoft.gpg; \
    if [ "${ID}" = "debian" ]; then \
        echo "deb [arch=amd64 signed-by=/usr/share/keyrings/microsoft.gpg] https://packages.microsoft.com/debian/${VERSION_ID}/prod ${VERSION_CODENAME} main" > /etc/apt/sources.list.d/mssql-release.list; \
    else \
        echo "Unsupported base image distro: ${ID}. Please use a Debian-based php image."; \
        exit 1; \
    fi; \
    apt-get update; \
    ACCEPT_EULA=Y apt-get install -y msodbcsql18; \
    apt-get install -y --no-install-recommends $PHPIZE_DEPS; \
    pecl install sqlsrv pdo_sqlsrv; \
    docker-php-ext-enable sqlsrv pdo_sqlsrv; \
    apt-get purge -y --auto-remove $PHPIZE_DEPS; \
    rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

EXPOSE 9000

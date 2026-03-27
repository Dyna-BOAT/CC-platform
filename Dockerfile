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
    # Debian 13 (trixie) currently causes signature/key issues for msodbcsql.
    # Use the Debian 12 (bookworm) Microsoft repo which is compatible.
    rm -f /usr/share/keyrings/microsoft.gpg; \
    curl -sSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor > /usr/share/keyrings/microsoft.gpg; \
    # Ensure key used by repo is present (seen on trixie builds)
    apt-get update && apt-get install -y --no-install-recommends dirmngr; \
    gpg --no-default-keyring --keyring /usr/share/keyrings/microsoft.gpg --keyserver keyserver.ubuntu.com --recv-keys EE4D7792F748182B || true; \
    echo "deb [arch=amd64 signed-by=/usr/share/keyrings/microsoft.gpg] https://packages.microsoft.com/debian/12/prod bookworm main" > /etc/apt/sources.list.d/mssql-release.list; \
    apt-get update; \
    DEBIAN_FRONTEND=noninteractive ACCEPT_EULA=Y apt-get install -y msodbcsql18; \
    apt-get install -y --no-install-recommends $PHPIZE_DEPS; \
    # Pin versions compatible with PHP 8.2 (latest PECL releases now require PHP >= 8.3)
    pecl install sqlsrv-5.12.0 pdo_sqlsrv-5.12.0; \
    docker-php-ext-enable sqlsrv pdo_sqlsrv; \
    apt-get purge -y --auto-remove $PHPIZE_DEPS; \
    rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# PHP upload limits (1G)
RUN set -eux; \
    { \
      echo "upload_max_filesize=1G"; \
      echo "post_max_size=1G"; \
      echo "memory_limit=1G"; \
      echo "max_file_uploads=50"; \
      echo "max_execution_time=600"; \
      echo "max_input_time=600"; \
    } > /usr/local/etc/php/conf.d/uploads.ini

# Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

EXPOSE 9000

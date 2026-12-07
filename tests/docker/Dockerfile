ARG PHP=8.4
FROM php:${PHP}-cli

# The PHP 8.0 image is based on Debian 11 (bullseye), which is end-of-life:
# its packages now live on archive.debian.org.
RUN if grep -qs bullseye /etc/apt/sources.list; then \
        sed -i 's#deb.debian.org#archive.debian.org#g' /etc/apt/sources.list; \
    fi \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pdo_mysql zip

RUN pecl install pcov && docker-php-ext-enable pcov

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /work

# Builder image for WordPress fixtures: PHP CLI + mysqli + WP-CLI.
# No MySQL client is installed: dumps run inside the database container.
ARG PHP=8.4
FROM php:${PHP}-cli

ARG WP_CLI=3.0.1

# Old PHP images sit on end-of-life Debian releases (jessie, stretch, buster,
# bullseye): their packages live on archive.debian.org, and the archived
# Release files and keys are expired, so the sources are marked trusted.
RUN if grep -qsE '(jessie|stretch|buster|bullseye)' /etc/apt/sources.list; then \
        sed -i -E \
            -e 's#https?://security\.debian\.org(/debian-security)?/?#http://archive.debian.org/debian-security/#' \
            -e 's#https?://deb\.debian\.org/debian#http://archive.debian.org/debian#' \
            -e '/-updates/d' \
            -e 's#^deb #deb [trusted=yes] #' \
            /etc/apt/sources.list; \
        echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99archive; \
    fi \
    && apt-get update \
    && apt-get install -y --no-install-recommends --allow-unauthenticated ca-certificates curl unzip libzip-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install mysqli zip \
    && echo "memory_limit=512M" > /usr/local/etc/php/conf.d/zz-memory.ini

RUN curl -fsSL -o /usr/local/bin/wp "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI}/wp-cli-${WP_CLI}.phar" \
    && chmod +x /usr/local/bin/wp \
    && wp --info --allow-root > /dev/null

ENV WP_CLI_ALLOW_ROOT=1

WORKDIR /var/www/html

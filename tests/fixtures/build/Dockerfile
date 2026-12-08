# Builder image for WordPress fixtures: PHP CLI + mysqli + WP-CLI.
# No MySQL client is installed: dumps run inside the database container.
ARG PHP=8.4
FROM php:${PHP}-cli

ARG WP_CLI=3.0.1

# Old PHP images are based on end-of-life Debian releases (stretch, buster,
# bullseye): their packages now live on archive.debian.org.
RUN if grep -qsE 'stretch|buster|bullseye' /etc/apt/sources.list; then \
        sed -i -e 's#deb.debian.org#archive.debian.org#g' -e 's#security.debian.org#archive.debian.org#g' -e '/-updates/d' /etc/apt/sources.list; \
        echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99archive; \
    fi \
    && apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl unzip libzip-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install mysqli zip \
    && echo "memory_limit=512M" > /usr/local/etc/php/conf.d/zz-memory.ini

RUN curl -fsSL -o /usr/local/bin/wp "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI}/wp-cli-${WP_CLI}.phar" \
    && chmod +x /usr/local/bin/wp \
    && wp --info --allow-root > /dev/null

ENV WP_CLI_ALLOW_ROOT=1

WORKDIR /var/www/html

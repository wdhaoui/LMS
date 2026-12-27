# Development image, shared by the php, webpack and worker services.
FROM php:8.2-apache

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions gd intl opcache pdo_mysql redis zip \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

# npm is also needed by PHP: the platform runs it to compile the themes.
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY php.ini /usr/local/etc/php/conf.d/zz-claroline.ini
COPY apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod headers

ENV COMPOSER_HOME=/home/app/.composer \
    npm_config_cache=/home/app/.npm \
    NODE_OPTIONS=--max-old-space-size=4096

# Give www-data the host user's ids, so files written in the bind mount belong to that user.
ARG UID=1000
ARG GID=1000
RUN groupmod -o -g "$GID" www-data \
    && usermod -o -u "$UID" -g "$GID" -d /home/app www-data \
    && mkdir -p /home/app \
    && chown -R www-data:www-data /home/app

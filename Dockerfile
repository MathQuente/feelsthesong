# syntax=docker/dockerfile:1
FROM php:8.4-fpm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg libicu-dev libpq-dev libzip-dev nginx \
    && docker-php-ext-install -j"$(nproc)" intl opcache pcntl pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf

WORKDIR /var/www/html


FROM base AS build

# The browser gets these baked into the JavaScript. The key is public by design.
ARG REVERB_APP_KEY
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https

RUN apt-get update && apt-get install -y --no-install-recommends git unzip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY . .

# Without the key the rooms would silently fall back to polling.
RUN test -n "$REVERB_APP_KEY" || (echo 'REVERB_APP_KEY is required to build the front end' && false)

# The dump publishes the Filament assets, and Wayfinder needs artisan during the Vite build.
RUN composer dump-autoload --no-dev --optimize \
    && VITE_REVERB_APP_KEY="$REVERB_APP_KEY" VITE_REVERB_PORT="$VITE_REVERB_PORT" VITE_REVERB_SCHEME="$VITE_REVERB_SCHEME" npm run build \
    && rm -rf node_modules \
    && php artisan event:cache \
    && php artisan view:cache \
    && php artisan filament:optimize


FROM base

ENV APP_ENV=production \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=pgsql

COPY --from=build /var/www/html /var/www/html
RUN chown -R www-data:www-data storage bootstrap/cache

USER www-data

# The PHP image stops with SIGQUIT; the start script and Render speak SIGTERM.
STOPSIGNAL SIGTERM

CMD ["bash", "docker/start.sh"]

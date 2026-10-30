# Kabelota for Railway (or any Docker host). One container runs the web server,
# the queue worker and the scheduler; uploads + SQLite live on a volume at /data.

# 0) Composer packages needed by the front-end build: the Filament admin theme imports vendor/filament/**/theme.css
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --ignore-platform-reqs

# 1) Front-end assets (Tailwind, Alpine, self-hosted fonts, Filament admin theme)
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
# theme.css imports vendor/filament and scans app/Filament for class names (Tailwind @source)
COPY --from=vendor /app/vendor/filament ./vendor/filament
COPY app/Filament ./app/Filament
RUN npm run build

# 2) PHP app on FrankenPHP
FROM dunglas/frankenphp:1-php8.4-bookworm

RUN install-php-extensions pdo_mysql pdo_sqlite gd intl zip bcmath pcntl opcache exif \
    && apt-get update \
    && apt-get install -y --no-install-recommends sqlite3 default-mysql-client unzip \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'upload_max_filesize=8M\npost_max_size=20M\nmemory_limit=256M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/99-kabelota.ini"

# Pengaman keamanan: PHP2Shell (CVE-2026-109618/109619) ditambal di PHP 8.4.27. Build gagal bila image dasar lebih lama
# (mis. cache mesin build), supaya versi rentan tidak pernah berjalan. Naikkan angkanya bila ada rilis keamanan berikutnya.
RUN php -r 'exit(version_compare(PHP_VERSION, "8.4.27", ">=") ? 0 : 1);' \
    || (echo "PHP $(php -r 'echo PHP_VERSION;') terlalu lama: butuh >= 8.4.27 (patch PHP2Shell). Bangun ulang tanpa cache." && exit 1)

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress

COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && chmod +x deploy/railway/start.sh

ENV APP_ENV=production \
    LOG_CHANNEL=stderr \
    DATA_DIR=/data

EXPOSE 8080
CMD ["deploy/railway/start.sh"]

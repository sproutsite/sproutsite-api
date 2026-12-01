FROM php:8.5-apache-bookworm AS php-base

FROM php-base AS dependencies
RUN apt-get update && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer/composer:2-bin /composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --classmap-authoritative

FROM php-base
COPY --from=dependencies /app/vendor/ /var/www/vendor/

COPY docker/api.ini /usr/local/etc/php/conf.d/sproutsite.ini
COPY docker/api.conf /etc/apache2/conf-available/sproutsite.conf
RUN a2enmod headers alias && a2enconf sproutsite && sed -i "/^[[:space:]]*CustomLog /d" /etc/apache2/sites-available/000-default.conf

RUN php -r 'new PDO("sqlite::memory:");' \
    && install -d -o www-data -g www-data -m 0700 /var/lib/sproutsite-api/test-data

COPY src/ /var/www/src/
COPY public/ /var/www/html/
COPY VERSION LICENSE /usr/local/share/sproutsite-api/
COPY licenses/ /usr/local/share/sproutsite-api/licenses/

HEALTHCHECK --interval=15s --timeout=3s --start-period=5s --retries=3 \
    CMD ["php", "-r", "$health = json_decode(@file_get_contents('http://127.0.0.1/healthz', false, stream_context_create(['http' => ['timeout' => 2]])) ?: '{}', true); exit(($health['status'] ?? null) === 'ok' ? 0 : 1);"]

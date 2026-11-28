FROM php:8.5-apache-bookworm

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

FROM php:8.5-apache-bookworm

COPY docker/api.ini /usr/local/etc/php/conf.d/sproutsite.ini
COPY docker/api.conf /etc/apache2/conf-available/sproutsite.conf
RUN a2enmod headers && a2enconf sproutsite && sed -i "/^[[:space:]]*CustomLog /d" /etc/apache2/sites-available/000-default.conf

COPY public/ /var/www/html/
COPY VERSION LICENSE /usr/local/share/sproutsite-api/
COPY licenses/ /usr/local/share/sproutsite-api/licenses/

HEALTHCHECK --interval=15s --timeout=3s --start-period=5s --retries=3 \
    CMD ["php", "-r", "exit(@file_get_contents('http://127.0.0.1/healthz', false, stream_context_create(['http' => ['timeout' => 2]])) === '{\"status\":\"ok\"}' ? 0 : 1);"]

FROM php:8.2-apache

ENV STORAGE_DIR=/data

COPY index.html api.php sitemap.xml /var/www/html/
COPY seed /seed
COPY uploads.conf /etc/apache2/conf-available/uploads.conf
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh

RUN a2dismod mpm_event mpm_worker mpm_prefork || true
RUN a2enmod mpm_prefork
RUN a2enconf uploads && chmod +x /usr/local/bin/docker-entrypoint.sh

CMD ["docker-entrypoint.sh"]

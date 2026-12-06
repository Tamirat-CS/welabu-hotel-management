FROM php:8.4-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
 && printf '<Directory /var/www/html/public>\n    Options -Indexes\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/welabu-public.conf \
 && a2enconf welabu-public

COPY . /var/www/html/

RUN mkdir -p /var/www/html/storage/logs /var/www/html/storage/cache /var/www/html/storage/backups /var/www/html/storage/uploads/payment_screenshots \
 && chown -R www-data:www-data /var/www/html/storage /var/www/html/public/uploads \
 && chmod -R 775 /var/www/html/storage /var/www/html/public/uploads

EXPOSE 80

CMD ["/bin/sh", "-c", "php /var/www/html/database/ensure_installed.php || true; LISTEN_PORT=${PORT:-80}; sed -i \"s/Listen 80/Listen ${LISTEN_PORT}/g\" /etc/apache2/ports.conf && sed -i \"s/:80/:${LISTEN_PORT}/g\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]

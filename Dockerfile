FROM php:8.6-apache

ENV PORT=10000

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev \
    && docker-php-ext-install curl mbstring pdo_mysql fileinfo \
    && apt-get purge -y libcurl4-openssl-dev libonig-dev \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite

COPY app/ /var/www/html/app/
COPY public/ /var/www/html/public/
COPY bin/ /var/www/html/bin/
COPY docker/apache/ports.conf.template /etc/apache2/ports.conf.template
COPY docker/apache/000-default.conf.template /etc/apache2/sites-available/000-default.conf.template
COPY docker/php/production.ini /usr/local/etc/php/conf.d/zz-clarity-production.ini
COPY docker/entrypoint.sh /usr/local/bin/clarity-entrypoint

RUN chmod 0755 /usr/local/bin/clarity-entrypoint \
    && mkdir -p /var/www/html/storage/private \
    && chown -R www-data:www-data /var/www/html/storage

EXPOSE 10000

ENTRYPOINT ["clarity-entrypoint"]
CMD ["apache2-foreground"]

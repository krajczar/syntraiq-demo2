# Syntraiq on-premise kép: php-fpm + nginx egy képben, két szolgáltatásként
# futtatva (docker-compose.yml). A vendor (mPDF) külön stage-ben készül.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress

FROM php:8.4-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        nginx-light \
        libonig-dev \
        libzip-dev \
        libpng-dev \
        fonts-nanum \
        mariadb-client \
        curl \
    && docker-php-ext-install pdo_mysql mbstring zip gd \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/syntraiq.ini
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/entrypoint.sh /usr/local/bin/syntraiq-entrypoint
RUN chmod +x /usr/local/bin/syntraiq-entrypoint

WORKDIR /var/www/html
COPY . /var/www/html
COPY --from=vendor /app/vendor /var/www/html/vendor

# config.php sosem kerül a képbe (környezeti változók adják a DB-t);
# a storage a compose volume-ra kerül, de üresen is működnie kell.
RUN rm -f /var/www/html/config.php \
    && mkdir -p storage/logs storage/backups storage/uploads storage/mpdf \
    && chown -R www-data:www-data storage \
    && chmod 750 storage storage/backups

ENV APP_TIMEZONE=Europe/Budapest
EXPOSE 80 9000
ENTRYPOINT ["syntraiq-entrypoint"]
CMD ["php-fpm"]

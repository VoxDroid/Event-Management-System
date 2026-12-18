# syntax=docker/dockerfile:1
FROM composer:2.8 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --optimize-autoloader

FROM php:8.4-apache

LABEL org.opencontainers.image.title="EMS — Event Management System" \
      org.opencontainers.image.source="https://github.com/VoxDroid/Event-Management-System" \
      org.opencontainers.image.licenses="MIT"

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libsqlite3-dev \
        libonig-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_sqlite \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/ems-entrypoint
RUN chmod +x /usr/local/bin/ems-entrypoint \
    && printf "expose_php = Off\ndate.timezone = UTC\nopcache.enable = 1\nopcache.validate_timestamps = 0\n" \
       > /usr/local/etc/php/conf.d/ems-production.ini

WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY bin ./bin
COPY config ./config
COPY database ./database
COPY public ./public
COPY src ./src
COPY templates ./templates
COPY composer.json ./

RUN mkdir -p /var/www/html/storage \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod 0750 /var/www/html/storage

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/api/health") !== false ? 0 : 1);'

ENTRYPOINT ["ems-entrypoint"]
CMD ["apache2-foreground"]

FROM php:8.3-cli-alpine

RUN apk add --no-cache bash git unzip icu-dev libzip-dev oniguruma-dev libxml2-dev \
    && docker-php-ext-install pdo_mysql mbstring intl zip simplexml

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# The optimized classmap includes generated BO/repository files, so source
# files must exist before Composer scans the classmap.
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-progress \
    && composer dump-autoload --optimize --no-dev --no-scripts \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

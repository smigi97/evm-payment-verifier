FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --ignore-platform-reqs --no-scripts \
 && composer dump-autoload --no-dev --optimize

FROM php:8.4-cli-alpine
WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY public ./public
RUN mkdir -p var && chown -R www-data:www-data var
USER www-data
EXPOSE 8080
# PHP's built-in server keeps the demo dependency-free. Put php-fpm + nginx in front for anything real.
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]

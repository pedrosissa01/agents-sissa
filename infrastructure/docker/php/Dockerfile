# Imagem PHP única para API (php-fpm), Horizon, Reverb e Scheduler.
# Todos os processos executam como o usuário sem privilégios "app" — nunca como root.
FROM php:8.5-fpm-alpine AS base

ARG UID=1000
ARG GID=1000

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql redis pcntl intl zip bcmath opcache sockets \
 && apk add --no-cache git unzip curl tini fcgi \
 && addgroup -g ${GID} app && adduser -D -u ${UID} -G app app \
 && mkdir -p /var/www/storage/artifacts /var/www/storage/backups /var/www/api && chown -R app:app /var/www/storage /var/www/api

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY infrastructure/docker/php/php.ini /usr/local/etc/php/conf.d/99-sissa.ini
COPY infrastructure/docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-sissa.conf

WORKDIR /var/www/api
ENV COMPOSER_HOME=/tmp/composer
USER app
EXPOSE 9000
ENTRYPOINT ["/sbin/tini", "--"]
CMD ["php-fpm", "-F"]

# ---- produção: código e dependências embutidos na imagem ----
FROM base AS production
COPY --chown=app:app apps/api /var/www/api
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && composer install --no-dev --optimize-autoloader --no-interaction --no-progress
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
USER app

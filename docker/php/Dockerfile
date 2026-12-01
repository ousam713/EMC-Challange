# syntax=docker/dockerfile:1.7

ARG PHP_IMAGE=php:8.3-fpm-bookworm

FROM composer:2 AS composer

FROM ${PHP_IMAGE} AS builder

USER root

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev \
        libzip-dev \
        libonig-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        intl \
        zip \
        mbstring \
        opcache \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

FROM ${PHP_IMAGE} AS runtime

USER root

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu72 \
        libzip4 \
        libonig5 \
    && rm -rf /var/lib/apt/lists/*

COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

ARG UID=1000
ARG GID=1000

RUN groupadd --gid "${GID}" --non-unique app 2>/dev/null || true \
    && useradd --uid "${UID}" --gid "${GID}" --non-unique \
        --create-home --shell /bin/bash app 2>/dev/null || true \
    && mkdir -p /var/www/html \
    && chown "${UID}:${GID}" /var/www/html

ENV COMPOSER_HOME=/home/app/.composer \
    COMPOSER_ALLOW_SUPERUSER=0 \
    APP_ENV=dev

WORKDIR /var/www/html

COPY docker/php/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

USER app

EXPOSE 9000

STOPSIGNAL SIGQUIT

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["php-fpm"]

FROM runtime AS dev

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

FROM runtime AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0

COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini

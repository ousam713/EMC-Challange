#!/bin/sh
set -e

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

if [ "${APP_ENV:-dev}" = "prod" ] && [ -f bin/console ]; then
    php bin/console cache:warmup --env=prod --no-debug || true
fi

exec "$@"

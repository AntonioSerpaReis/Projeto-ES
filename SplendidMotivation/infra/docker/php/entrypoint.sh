#!/bin/sh
set -e

# Só o serviço "app" prepara o projeto (vendor/, .env, APP_KEY). O "queue" partilha o
# mesmo volume de vendor/ e arranca depois de a "app" estar saudável (SKIP_SETUP=1).
if [ "${SKIP_SETUP:-0}" != "1" ]; then
    # O vendor/ vive num volume nomeado: instala no primeiro arranque
    # ou quando o composer.lock muda.
    if [ -f composer.json ]; then
        if [ ! -f vendor/autoload.php ] || [ composer.lock -nt vendor/autoload.php ]; then
            composer install --no-interaction --prefer-dist
            touch vendor/autoload.php
        fi
    fi

    if [ ! -f .env ] && [ -f .env.example ]; then
        cp .env.example .env
    fi

    if [ -f .env ] && ! grep -q '^APP_KEY=base64:' .env; then
        php artisan key:generate --no-interaction
    fi
fi

exec "$@"

#!/bin/sh
# Arranque da imagem de produção: as variáveis (Secret + ConfigMap do Kubernetes) só existem
# agora, por isso as caches do Laravel (config, rotas, views, eventos) geram-se aqui e não no build.
set -e

if [ "${LARAVEL_OPTIMIZE:-1}" = "1" ]; then
    php artisan optimize --no-interaction
fi

exec "$@"

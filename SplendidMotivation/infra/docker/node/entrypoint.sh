#!/bin/sh
set -e

# O node_modules/ vive num volume nomeado: instala no primeiro arranque
# ou quando o package-lock.json muda.
if [ -f package.json ]; then
    if [ ! -f node_modules/.installed ] || [ package-lock.json -nt node_modules/.installed ]; then
        npm install
        touch node_modules/.installed
    fi
fi

exec "$@"

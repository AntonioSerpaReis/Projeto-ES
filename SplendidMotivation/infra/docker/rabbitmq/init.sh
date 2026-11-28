#!/bin/sh
# Declara a exchange de eventos (topic, durável) pela API de gestão do RabbitMQ.
# Idempotente: voltar a declarar com os mesmos argumentos não altera nada.
set -e

API="http://rabbitmq:15672/api"
VHOST_ENC=$(printf '%s' "${RABBITMQ_VHOST}" | sed 's#/#%2F#g')

curl -fsS -u "${RABBITMQ_USER}:${RABBITMQ_PASSWORD}" \
    -H 'content-type: application/json' \
    -X PUT "${API}/exchanges/${VHOST_ENC}/${RABBITMQ_EXCHANGE}" \
    -d '{"type":"topic","durable":true,"auto_delete":false,"internal":false,"arguments":{}}'

echo "Exchange '${RABBITMQ_EXCHANGE}' pronta no vhost '${RABBITMQ_VHOST}'."

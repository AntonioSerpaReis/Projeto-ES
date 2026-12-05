# Imagem PHP da app Laravel (serviços app e queue do docker-compose.yml).
# Stage "dev": código montado por bind mount, servidor do artisan.
# Produção (Fase 3, Kubernetes): Dockerfile.prod nesta pasta (FrankenPHP, código dentro da imagem).

FROM php:8.4-cli-bookworm AS base

# pdo_mysql: MySQL · bcmath: preços e cálculos · intl: datas/números pt_PT
# zip: composer · pcntl: queue:work/Reverb · sockets: AMQP (RabbitMQ)
# exif + gd: conversões de imagem do spatie/laravel-medialibrary
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip pcntl sockets exif gd \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

FROM base AS dev

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

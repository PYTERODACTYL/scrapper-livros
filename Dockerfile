FROM php:8.4-fpm

# git/unzip: usados pelo Composer para baixar pacotes.
# pdo_mysql: driver do MySQL. pcntl: o queue:work usa sinais para timeout e parada graciosa.
# bcmath: comparação de preços com bccomp (dinheiro nunca em float).
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && docker-php-ext-install pdo_mysql pcntl bcmath \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

# O código não é copiado para a imagem: entra por bind mount (ver docker-compose.yml).
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

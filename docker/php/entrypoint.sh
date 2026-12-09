#!/bin/sh
set -e

# Só o container "app" (php-fpm) prepara o projeto. O worker usa a mesma imagem,
# mas só sobe depois que o app fica healthy, evitando duas instalações em paralelo.
if [ "$1" = "php-fpm" ]; then
    if [ ! -f vendor/autoload.php ]; then
        composer install --no-interaction --prefer-dist
    fi

    if grep -q '^APP_KEY=$' .env; then
        php artisan key:generate --force
    fi

    php artisan migrate --force

    # Em hosts Linux o bind mount mantém o dono do host; o php-fpm roda como www-data.
    chown -R www-data:www-data storage bootstrap/cache
fi

exec "$@"

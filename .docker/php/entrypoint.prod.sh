#!/bin/sh
# .docker/php/entrypoint.prod.sh
#
# Arranque de la API en PRODUCCIÓN. Se ejecuta cada vez que inicia el contenedor
# (api y scheduler) y luego cede el control al comando del servicio (php-fpm o
# schedule:work).
set -e

# Solo el contenedor "api" prepara la aplicación; el "scheduler" usa la misma
# imagen pero no debe repetir las migraciones al mismo tiempo.
if [ "${SKYED_PREPARAR:-false}" = "true" ]; then
    # 1. Migraciones pendientes (--force es obligatorio con APP_ENV=production).
    if [ "${SKYED_MIGRAR:-false}" = "true" ]; then
        echo "[skyed] Ejecutando migraciones pendientes..."
        php artisan migrate --force --no-interaction
    fi

    # 2. Enlace public/storage (fotos de eventos, perfiles...).
    php artisan storage:link --force >/dev/null 2>&1 || true
fi

# 3. Cachés de producción: config:cache, route:cache, view:cache y event:cache.
#    Se generan aquí (y no al construir la imagen) porque leen las variables del
#    .env de producción, que solo existen cuando el contenedor arranca.
echo "[skyed] Generando cachés de configuración y rutas..."
php artisan optimize --no-interaction

exec "$@"

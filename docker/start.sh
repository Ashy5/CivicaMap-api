#!/bin/sh
set -e

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

php artisan config:clear
php artisan migrate --force

# Primer despliegue: define RUN_SEEDERS=true para crear el admin de prueba y el catálogo.
if [ "$RUN_SEEDERS" = "true" ]; then
  php artisan db:seed --force
fi

php artisan storage:link >/dev/null 2>&1 || true

echo "CivicaMap API escuchando en el puerto ${PORT:-8080}"
cd public
exec php -S 0.0.0.0:"${PORT:-8080}" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php

#!/bin/sh
set -e

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

php artisan config:clear

# Espera a que MySQL acepte conexiones (hasta ~2 min)
n=0
until php artisan migrate --force; do
  n=$((n+1))
  if [ "$n" -ge 24 ]; then
    echo "No se pudo conectar/migrar tras $n intentos"
    exit 1
  fi
  echo "Esperando a MySQL... intento $n/24"
  sleep 5
done

# Primer despliegue: define RUN_SEEDERS=true para crear el admin de prueba y el catálogo.
if [ "$RUN_SEEDERS" = "true" ]; then
  php artisan db:seed --force
fi

php artisan storage:link >/dev/null 2>&1 || true

echo "CivicaMap API escuchando en el puerto ${PORT:-8080}"

# El router de Laravel usa el directorio actual como carpeta pública
cd public
exec php -S 0.0.0.0:"${PORT:-8080}" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
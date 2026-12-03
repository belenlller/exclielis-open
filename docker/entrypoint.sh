#!/bin/sh
set -e

# --- Staging/demo opcional: SQLite con datos demo (sin PHI) ---
# Si SEED_DEMO=true, prepara el archivo SQLite y siembra el DatabaseSeeder (demo).
if [ "$SEED_DEMO" = "true" ]; then
    DB_FILE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "$DB_FILE")"
    touch "$DB_FILE"
    chown -R www-data:www-data "$(dirname "$DB_FILE")"
fi

# Cachear configuración y vistas (las rutas no se cachean).
php artisan config:cache
php artisan view:cache

if [ "$SEED_DEMO" = "true" ]; then
    echo "Sembrando datos demo en SQLite (sin PHI)..."
    php artisan migrate:fresh --seed --force
elif [ "$RUN_MIGRATIONS" = "true" ]; then
    echo "Ejecutando migraciones de base de datos..."
    php artisan migrate --force
fi

# Catálogos idempotentes y usuarios de prueba. Seguro de re-correr: firstOrCreate.
if [ "$SEED_CATALOGS" = "true" ]; then
    echo "Sembrando catálogos idempotentes y usuarios de prueba..."
    php artisan db:seed --class=DemoUsersSeeder --force
    php artisan db:seed --class=WarehouseSeeder --force
    # Estos tres no los alcanzaba ninguna rama del arranque, así que en un contenedor
    # sin shell no se podían ejecutar nunca. Idempotentes.
    php artisan db:seed --class=AnalyteReferenceSeeder --force || true  # catálogo de analitos y sus rangos de referencia LOINC/UCUM — el corazón de un laboratorio
    php artisan db:seed --class=CieCodeSeeder --force || true  # catálogo CIE
    php artisan db:seed --class=AiModelsSeeder --force || true  # modelos de IA disponibles
fi

# Reindexar el buscador (Meilisearch). Idempotente: scout:import re-sube los docs.
# Se activa puntualmente al provisionar/reindexar; puede quitarse después.
if [ "$SCOUT_IMPORT" = "true" ]; then
    echo "Reindexando pacientes y estudios en el buscador..."
    php artisan scout:import "App\\Models\\Patient" || echo "scout:import Patient falló (continúo)"
    php artisan scout:import "App\\Models\\StudyType" || echo "scout:import StudyType falló (continúo)"
fi

exec "$@"

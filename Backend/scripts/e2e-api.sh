#!/usr/bin/env bash
# API de los tests E2E de Playwright (docs/frontend/e2e.md): rehace la base de datos de los E2E con
# E2eSeeder y sirve la API en el puerto 8000. La usan el CI y Frontend/compose.e2e.yml; el entorno
# (base de datos, caché, correo…) llega por variables, que mandan sobre el .env.
#
# Uso: DB_DATABASE=kudos_e2e … Backend/scripts/e2e-api.sh
set -euo pipefail

cd "$(dirname "$0")/.."

# migrate:fresh borra la base de datos entera: solo se permite contra la de los E2E.
if [ "${DB_DATABASE:-}" != "kudos_e2e" ]; then
    echo "e2e-api.sh solo funciona con DB_DATABASE=kudos_e2e (ahora: '${DB_DATABASE:-}')." >&2
    exit 1
fi

# Clave de usar y tirar si no llega otra: los datos y los tokens solo viven durante la ejecución.
if [ -z "${APP_KEY:-}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# Segunda comprobación, con lo que Laravel usa de verdad (variables, .env, config/ y un DB_URL, que manda
# sobre DB_DATABASE): la base de datos de la conexión por defecto, que es la que migrate:fresh vacía. Crear
# la conexión no abre todavía la conexión con PostgreSQL.
CONFIGURED_DB="$(php artisan tinker --no-interaction --execute 'echo DB::connection()->getDatabaseName();' | tail -n 1)"
if [ "$CONFIGURED_DB" != "kudos_e2e" ]; then
    echo "e2e-api.sh: Laravel apunta a la base de datos '${CONFIGURED_DB}', no a kudos_e2e. No se migra nada." >&2
    exit 1
fi

php artisan migrate:fresh --seed --seeder=E2eSeeder --force --no-interaction

# Servidor integrado de PHP y no `artisan serve`: este último arranca el servidor con solo unas pocas
# variables de entorno y el resto saldría del .env (en local, la base de datos de desarrollo). El router
# de Laravel busca index.php en la carpeta actual, como hace `artisan serve`.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
cd public
exec php -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php

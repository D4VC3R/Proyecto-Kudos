#!/usr/bin/env bash
# Despliegue de la API de Kudos en el VPS. Uso, desde la raíz del repositorio:
#
#   ./deploy.sh <etiqueta>   git pull + descarga de GHCR de las imágenes con esa etiqueta
#                            (SHA corto del commit o "main") + migraciones + arranque
#   ./deploy.sh              igual, pero construyendo las imágenes aquí (primer despliegue)
#   SKIP_PULL=1 ./deploy.sh  sin git pull (para probar en local)
# La etiqueta desplegada y la anterior quedan en .deployed-tag (raíz del repositorio):
# para volver atrás, ./deploy.sh <anterior>.
#
# El frontend no se despliega aquí: Vercel lo construye solo al hacer push a main.

# -e: parar en el primer error, en vez de seguir y dejar el despliegue a medias.
# -u: error si se usa una variable sin definir. -o pipefail: un fallo dentro de una tubería cuenta.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "$0")" && pwd)"
DEPLOYED_TAG_FILE="${DEPLOYED_TAG_FILE:-$REPO_ROOT/.deployed-tag}"
# El mismo registro que compose.prod.yml.
IMAGE_PREFIX="ghcr.io/d4vc3r"

TAG="${1:-}"
if [[ -n "$TAG" ]]; then
    # Un SHA completo se acorta a los 7 caracteres con que el CI etiqueta las imágenes.
    if [[ "$TAG" =~ ^[0-9a-f]{40}$ ]]; then
        TAG="${TAG:0:7}"
    fi
    if [[ ! "$TAG" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$ ]]; then
        echo "Etiqueta no válida: $TAG" >&2
        exit 1
    fi
fi
# Sin etiqueta, lo construido aquí se etiqueta "main", el valor por defecto de compose.prod.yml.
export KUDOS_TAG="${TAG:-main}"

cd "$REPO_ROOT/Backend"

if [[ ! -f .env.production ]]; then
    echo "Falta Backend/.env.production (cópialo de .env.production.example y rellénalo)." >&2
    exit 1
fi

# Todas las órdenes de Compose usan el fichero y las variables de producción.
dc() { docker compose -f compose.prod.yml --env-file .env.production "$@"; }

if [[ "${SKIP_PULL:-0}" != "1" ]]; then
    echo "==> Actualizando código"
    # --ff-only: si alguien editó algo en el servidor, falla en vez de mezclar cambios en silencio.
    git pull --ff-only origin main
fi

if [[ -n "$TAG" ]]; then
    echo "==> Descargando imágenes ($KUDOS_TAG)"
    # Solo las propias: worker y scheduler comparten la imagen de app; postgres y redis no cambian.
    dc pull app nginx
else
    echo "==> Construyendo imágenes"
    dc build
fi
# Si la descarga no trajo las dos imágenes, se para aquí, antes de migrar.
docker image inspect "$IMAGE_PREFIX/kudos-api:$KUDOS_TAG" "$IMAGE_PREFIX/kudos-web:$KUDOS_TAG" >/dev/null
# deploy/backup-storage.sh usa kudos-api:latest con --pull never: el alias apunta a la desplegada.
docker tag "$IMAGE_PREFIX/kudos-api:$KUDOS_TAG" kudos-api:latest

echo "==> Aplicando migraciones"
# Con el código nuevo y ANTES de reemplazar los contenedores: el esquema ya está listo cuando
# la versión nueva empieza a atender peticiones. --force evita la confirmación de producción.
dc run --rm app php artisan migrate --force

echo "==> Arrancando servicios"
# Solo recrea los contenedores cuya imagen o configuración ha cambiado.
# La caché de config/rutas la genera el entrypoint de cada contenedor al arrancar.
dc up -d --remove-orphans

echo "==> Estado"
dc ps

# Después de arrancar: si algo falla antes, set -e sale y el fichero sigue con la versión en marcha.
previous_tag="$(sed -n 's/^current=//p' "$DEPLOYED_TAG_FILE" 2>/dev/null || true)"
if [[ "$previous_tag" == "$KUDOS_TAG" ]]; then
    previous_tag="$(sed -n 's/^previous=//p' "$DEPLOYED_TAG_FILE" 2>/dev/null || true)"
fi
printf 'current=%s\nprevious=%s\n' "$KUDOS_TAG" "$previous_tag" > "$DEPLOYED_TAG_FILE.tmp"
mv "$DEPLOYED_TAG_FILE.tmp" "$DEPLOYED_TAG_FILE"

# Borra las imágenes antiguas (disco de 40 GB). Las etiquetas descargadas no quedan colgantes:
# se conservan la desplegada, la anterior (vuelta atrás rápida) y main; el resto solo ocupa disco.
docker image ls --format '{{.Repository}}:{{.Tag}}' \
    | grep -E "^$IMAGE_PREFIX/kudos-(api|web):" \
    | grep -v -E ":(main|$KUDOS_TAG${previous_tag:+|$previous_tag})\$" \
    | xargs -r docker image rm >/dev/null || true
docker image prune -f >/dev/null

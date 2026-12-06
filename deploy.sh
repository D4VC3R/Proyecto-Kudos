#!/usr/bin/env bash
# Despliegue de la API de Kudos en el VPS. Uso, desde la raíz del repositorio:
#
#   ./deploy.sh <etiqueta>   git pull + descarga de GHCR de las imágenes con esa etiqueta
#                            (SHA corto del commit o "main") + migraciones + arranque
#   ./deploy.sh              igual, pero construyendo las imágenes aquí (primer despliegue)
#   SKIP_PULL=1 ./deploy.sh  sin git pull (para probar en local)
#   SKIP_BACKUP=1 ./deploy.sh <etiqueta>
#                            sin copia previa de la base de datos (solo el primer despliegue,
#                            cuando aún no hay base de datos que copiar)
# Antes de migrar copia la base de datos y, tras arrancar, comprueba /up: si no responde (o los
# servicios no arrancan), vuelve a la versión de .deployed-tag y sale con error.
# La etiqueta desplegada y la anterior quedan en .deployed-tag (raíz del repositorio):
# para volver atrás a mano, ./deploy.sh <anterior>.
#
# El frontend no se despliega aquí: lo publica el workflow de despliegue con el deploy hook de
# Vercel, cuando la API ya está sana.

# -e: parar en el primer error, en vez de seguir y dejar el despliegue a medias.
# -u: error si se usa una variable sin definir. -o pipefail: un fallo dentro de una tubería cuenta.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "$0")" && pwd)"
DEPLOYED_TAG_FILE="${DEPLOYED_TAG_FILE:-$REPO_ROOT/.deployed-tag}"
# El mismo registro que compose.prod.yml.
IMAGE_PREFIX="ghcr.io/d4vc3r"
# /up lo sirve el nginx interno en el puerto que publica compose.prod.yml.
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1:8001/up}"
HEALTH_RETRIES="${HEALTH_RETRIES:-24}"
HEALTH_DELAY="${HEALTH_DELAY:-5}"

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

# Se reintenta porque el entrypoint genera las cachés de config y rutas al arrancar, y hasta
# entonces /up no responde.
api_healthy() {
    local attempt
    for ((attempt = 1; attempt <= HEALTH_RETRIES; attempt++)); do
        if curl -fs -o /dev/null --max-time 5 "$HEALTH_URL"; then
            return 0
        fi
        sleep "$HEALTH_DELAY"
    done
    return 1
}

# Vuelve a la versión que estaba en marcha (running_tag) cuando la nueva no arranca o no responde
# en /up; $1 es el motivo. Siempre sale con error: el despliegue ha fallado aunque la vuelta
# atrás funcione. Si esta también falla, lo dice y sale: nunca reintenta otra vuelta.
rollback() {
    echo "==> $1" >&2
    # Volver a la imagen anterior no deshace las migraciones: hay que avisarlo antes de intentar nada.
    echo "AVISO: las migraciones de $KUDOS_TAG NO se han deshecho. Si la versión anterior falla con el esquema nuevo, restaura la copia de antes de migrar (docs/infra/produccion.md §7)." >&2
    if [[ -z "$running_tag" || "$running_tag" == "$KUDOS_TAG" ]]; then
        echo "No hay una versión anterior distinta en $DEPLOYED_TAG_FILE: no se vuelve atrás." >&2
        exit 1
    fi
    echo "==> Volviendo a $running_tag" >&2
    export KUDOS_TAG="$running_tag"
    # Normalmente las imágenes anteriores siguen en disco (la poda conserva la anterior).
    # Los pasos se encadenan con || en vez de depender de set -e, que dentro de un "if" no actúa:
    # así el primero que falle da el aviso en lugar de cortar sin explicar nada.
    if ! { docker image inspect "$IMAGE_PREFIX/kudos-api:$KUDOS_TAG" "$IMAGE_PREFIX/kudos-web:$KUDOS_TAG" >/dev/null 2>&1 || dc pull app nginx; } \
        || ! docker tag "$IMAGE_PREFIX/kudos-api:$KUDOS_TAG" kudos-api:latest \
        || ! dc up -d --remove-orphans; then
        echo "La vuelta atrás a $KUDOS_TAG ha fallado: revisa kudos-dc logs y restaura a mano." >&2
        exit 1
    fi
    if api_healthy; then
        echo "==> Vuelta atrás completada: en marcha $KUDOS_TAG" >&2
    else
        echo "La versión $KUDOS_TAG tampoco responde en /up: revisa kudos-dc logs." >&2
    fi
    # .deployed-tag no se toca: sigue apuntando a la versión que estaba en marcha.
    exit 1
}

if [[ "${SKIP_PULL:-0}" != "1" ]]; then
    echo "==> Actualizando código"
    # --ff-only: si alguien editó algo en el servidor, falla en vez de mezclar cambios en silencio.
    git pull --ff-only origin main
fi

if [[ "${SKIP_BACKUP:-0}" == "1" ]]; then
    echo "==> Sin copia de la base de datos (SKIP_BACKUP=1, solo en el primer despliegue)"
else
    echo "==> Copiando la base de datos"
    # Volver a la imagen anterior no deshace una migración: sin copia no se migra.
    if ! "$REPO_ROOT/deploy/backup-db.sh"; then
        echo "La copia de la base de datos ha fallado: no se sigue (no se ha cambiado nada)." >&2
        exit 1
    fi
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

# Versión que está en marcha: a ella se vuelve si la nueva no responde en /up.
running_tag="$(sed -n 's/^current=//p' "$DEPLOYED_TAG_FILE" 2>/dev/null || true)"

echo "==> Aplicando migraciones"
# Con el código nuevo y ANTES de reemplazar los contenedores: el esquema ya está listo cuando
# la versión nueva empieza a atender peticiones. --force evita la confirmación de producción.
if ! dc run --rm app php artisan migrate --force; then
    echo "Las migraciones han fallado: los contenedores siguen con la versión anterior. Si el esquema ha quedado a medias, restaura la copia (docs/infra/produccion.md §7)." >&2
    exit 1
fi

# deploy/backup-storage.sh usa kudos-api:latest con --pull never: el alias apunta a la desplegada.
# Después de migrar: si las migraciones fallan, sigue apuntando a la versión en marcha.
docker tag "$IMAGE_PREFIX/kudos-api:$KUDOS_TAG" kudos-api:latest

echo "==> Arrancando servicios"
# Solo recrea los contenedores cuya imagen o configuración ha cambiado.
# La caché de config/rutas la genera el entrypoint de cada contenedor al arrancar.
if ! dc up -d --remove-orphans; then
    # Con etiqueta, un arranque fallido se trata como un /up caído. Sin ella (primer despliegue)
    # no hay versión anterior a la que volver.
    if [[ -n "$TAG" ]]; then
        rollback "No se han podido arrancar los servicios con $KUDOS_TAG"
    fi
    exit 1
fi

echo "==> Estado"
dc ps

echo "==> Comprobando $HEALTH_URL"
api_healthy || rollback "La API no responde en $HEALTH_URL con $KUDOS_TAG"

# Solo si /up responde: si algo falla antes, el fichero sigue con la versión en marcha.
previous_tag="$running_tag"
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

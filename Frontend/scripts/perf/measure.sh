#!/usr/bin/env bash
# Medición de rendimiento del frontend (docs/frontend/rendimiento.md): compila la SPA, la sirve con `vite preview`
# y lanza measure.mjs en la imagen de Playwright de compose.e2e.yml, sin Node en el host.
# Uso (desde cualquier carpeta):
#   Frontend/scripts/perf/measure.sh --mode cls,lcp --routes /,/peliculas/explore [--profiles mobile] [--runs 5]
#   Frontend/scripts/perf/measure.sh --mode heights --routes /peliculas --selector 'main section' [--hold REGEX]…
#   Frontend/scripts/perf/measure.sh --mode modal --routes '/,/mis-listas=Nueva lista' --auth
# Opciones de este script (el resto pasa a measure.mjs):
#   --api sail|e2e|URL  API contra la que se compila y se mide (por defecto sail; con --auth, e2e).
#                       sail: la de desarrollo en http://localhost:8095 (KUDOS_PERF_SAIL_URL la cambia), sin sesión.
#                       Con sail o una URL, la SPA se sirve en el localhost:5174 de la red propia del contenedor: no
#                       choca con el servidor de desarrollo del host.
#                       e2e: la de compose.e2e.yml (base kudos_e2e en memoria); la levanta y la para si no estaba.
#   --compare REF       mide también el Frontend/ de REF (p. ej. main) y da la tabla de los dos.
#   --out DIR           carpeta de salida (por defecto .claude/ciclo/perf/).
#   --auth              con sesión (solo con la API de los E2E).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FRONTEND_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
REPO_ROOT="$(cd "$FRONTEND_DIR/.." && pwd)"
COMPOSE=(docker compose -f "$FRONTEND_DIR/compose.e2e.yml")

API="" COMPARE="" OUT="" AUTH=0
ARGS=()
while [ "$#" -gt 0 ]; do
  case "$1" in
    --api | --compare | --out)
      [ "$#" -ge 2 ] || { echo "measure.sh: falta el valor de $1" >&2; exit 2; }
      declare "$(echo "${1#--}" | tr '[:lower:]' '[:upper:]')=$2"
      shift 2
      ;;
    --api=* | --compare=* | --out=*)
      KEY="${1%%=*}"
      declare "$(echo "${KEY#--}" | tr '[:lower:]' '[:upper:]')=${1#*=}"
      shift
      ;;
    --auth)
      AUTH=1
      ARGS+=("$1")
      shift
      ;;
    *)
      ARGS+=("$1")
      shift
      ;;
  esac
done

# Una sesión deja un token en la base de datos de la API: solo se permite con la de los E2E, que vive en memoria.
if [ "$AUTH" = 1 ]; then
  API="${API:-e2e}"
  if [ "$API" != e2e ]; then
    echo "measure.sh: --auth solo funciona con --api e2e (no se escriben tokens en kudos_db ni en otras bases)." >&2
    exit 2
  fi
fi
API="${API:-sail}"

STARTED_E2E=0
TMP_REF=""
cleanup() {
  if [ -n "$TMP_REF" ]; then rm -rf "$TMP_REF"; fi
  if [ "$STARTED_E2E" = 1 ]; then "${COMPOSE[@]}" down >/dev/null 2>&1 || true; fi
}
trap cleanup EXIT

# Con sail o una URL, el contenedor tiene su propia red: su localhost:5174 está libre aunque el servidor de desarrollo
# ocupe el del host, y el navegador sigue viendo la SPA en el origen que admite el CORS de la API (FRONTEND_URL).
# Desde dentro, el localhost del host es host.docker.internal.
container_url() {
  if [[ "$1" =~ ^(https?://)(localhost|127\.0\.0\.1|\[::1\])(:[0-9]+)?(/.*)?$ ]]; then
    echo "${BASH_REMATCH[1]}host.docker.internal${BASH_REMATCH[3]}${BASH_REMATCH[4]}"
  else
    echo "$1"
  fi
}

case "$API" in
  sail)
    HOST_API_URL="${KUDOS_PERF_SAIL_URL:-http://localhost:8095}"
    # El CORS de la API de desarrollo admite el FRONTEND_URL de Backend/.env, que en local es este.
    APP_URL="http://localhost:5174"
    NETWORK=bridge
    ;;
  e2e)
    API_URL="http://127.0.0.1:8000"
    APP_URL="http://127.0.0.1:4174"
    if [ -z "$("${COMPOSE[@]}" ps -q --status running api)" ]; then
      STARTED_E2E=1
      echo "Levantando la API de los E2E…" >&2
      "${COMPOSE[@]}" up -d --wait api >&2
    fi
    # Comparte la red de la API, como el servicio playwright: no hace falta publicar puertos.
    NETWORK="container:$("${COMPOSE[@]}" ps -q api)"
    ;;
  http://* | https://*)
    HOST_API_URL="${API%/}"
    APP_URL="http://localhost:5174"
    NETWORK=bridge
    API=url
    ;;
  *)
    echo "measure.sh: --api admite sail, e2e o una URL" >&2
    exit 2
    ;;
esac

NETWORK_ARGS=(--network "$NETWORK")
if [ "$NETWORK" = bridge ]; then
  if ! curl -fsS -o /dev/null "$HOST_API_URL/up"; then
    echo "measure.sh: la API no responde en $HOST_API_URL/up (¿está levantado Sail?)." >&2
    exit 2
  fi
  API_URL="$(container_url "$HOST_API_URL")"
  NETWORK_ARGS+=(--add-host host.docker.internal:host-gateway)
fi

# La imagen de Playwright de los E2E (trae pnpm y los navegadores de la versión de package.json).
IMAGE="$(sed -n 's/^ *image: *\(kudos-e2e-playwright:.*\)$/\1/p' "$FRONTEND_DIR/compose.e2e.yml")"
if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  "${COMPOSE[@]}" build playwright >&2
fi

label() {
  local name hash dirty=""
  name="$1"
  hash="$(git -C "$REPO_ROOT" rev-parse --short "$2^{commit}")"
  if [ "${3:-}" = worktree ] && [ -n "$(git -C "$REPO_ROOT" status --porcelain -- Frontend)" ]; then dirty="+cambios"; fi
  # Un commit ya abreviado no se repite.
  case "$hash" in "$name"*) name="" ;; esac
  echo "${name:+$name@}$hash$dirty"
}

MOUNTS=()
BUILDS=()
if [ -n "$COMPARE" ]; then
  TMP_REF="$(mktemp -d "${TMPDIR:-/tmp}/kudos-perf.XXXXXX")"
  git -C "$REPO_ROOT" archive --format=tar "$COMPARE" Frontend | tar -x -C "$TMP_REF"
  MOUNTS+=(-v "$TMP_REF/Frontend:/ref")
  BUILDS+=(--build "$(label "$COMPARE" "$COMPARE")=/ref")
fi
BUILDS+=(--build "$(label "$(git -C "$REPO_ROOT" branch --show-current || true)" HEAD worktree)=/app")

OUT="${OUT:-$REPO_ROOT/.claude/ciclo/perf}"
mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"

# Los volúmenes de node_modules y del almacén de pnpm son los del servicio playwright (proyecto kudos-e2e).
# El build de REF reutiliza node_modules si su pnpm-lock.yaml es el mismo; si no, instala el suyo.
docker run --rm --init "${NETWORK_ARGS[@]}" --shm-size=1g --user "$(id -u):$(id -g)" -e HOME=/tmp \
  -v "$FRONTEND_DIR:/app" -v kudos-e2e_e2e-node_modules:/app/node_modules -v kudos-e2e_e2e-pnpm-store:/pnpm/store \
  -v "$OUT:/out" ${MOUNTS[@]+"${MOUNTS[@]}"} -w /app --entrypoint sh "$IMAGE" -c '
    set -e
    pnpm install --frozen-lockfile --store-dir /pnpm/store --reporter=silent >&2
    if [ -d /ref ]; then
      if cmp -s /app/pnpm-lock.yaml /ref/pnpm-lock.yaml; then ln -s /app/node_modules /ref/node_modules
      else (cd /ref && pnpm install --frozen-lockfile --store-dir /pnpm/store --reporter=silent >&2); fi
    fi
    exec node scripts/perf/measure.mjs "$@"' sh \
  --api-url "$API_URL" --api-kind "$API" --app-url "$APP_URL" --out /out "${BUILDS[@]}" ${ARGS[@]+"${ARGS[@]}"}
echo "Resultados en $OUT" >&2

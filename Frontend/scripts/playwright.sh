# shellcheck shell=bash
# Lo cargan visual-check.sh, og-image.sh y perf/measure.sh, que definen antes FRONTEND_DIR: ejecutan su script en la imagen
# de Playwright de compose.e2e.yml, sin instalar nada en el host.
COMPOSE=(docker compose -f "$FRONTEND_DIR/compose.e2e.yml")

# playwright_run [argumentos de docker run]… -- 'orden de sh' [argumentos de la orden]…
# Frontend/ es /app, y sus dependencias, las del servicio playwright (los volúmenes del proyecto kudos-e2e).
playwright_run() {
  local docker_args=() image command
  while [ "$1" != -- ]; do docker_args+=("$1"); shift; done
  command="$2"
  shift 2
  image="$(sed -n 's/^ *image: *\(kudos-e2e-playwright:.*\)$/\1/p' "$FRONTEND_DIR/compose.e2e.yml")"
  docker image inspect "$image" >/dev/null 2>&1 || "${COMPOSE[@]}" build playwright >&2
  docker run --rm --init --shm-size=1g --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$FRONTEND_DIR:/app" \
    -v kudos-e2e_e2e-node_modules:/app/node_modules -v kudos-e2e_e2e-pnpm-store:/pnpm/store \
    ${docker_args[@]+"${docker_args[@]}"} -w /app --entrypoint sh "$image" -c "set -e
pnpm install --frozen-lockfile --store-dir /pnpm/store --reporter=silent >&2
$command" sh "$@"
}

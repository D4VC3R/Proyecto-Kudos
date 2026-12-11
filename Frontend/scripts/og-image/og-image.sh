#!/usr/bin/env bash
# Regenera public/og.png desde og-image.html con la imagen de Playwright, sin instalar nada en el host.
# Uso (desde cualquier carpeta): Frontend/scripts/og-image/og-image.sh
# Las fuentes salen de node_modules, que vive en el volumen de compose.yml: antes, `docker compose run --rm kudos-frontend pnpm install`.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FRONTEND_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
IMAGE="${VISUAL_CHECK_IMAGE:-mcr.microsoft.com/playwright/mcp:latest}"
VOLUME="${OG_IMAGE_NODE_MODULES_VOLUME:-frontend_frontend-node_modules}"

if ! docker volume inspect "$VOLUME" > /dev/null 2>&1; then
  echo "No existe el volumen $VOLUME con las dependencias del frontend. Instálalas antes con compose.yml." >&2
  exit 1
fi

docker run --rm --shm-size=1g --user "$(id -u):$(id -g)" -e HOME=/tmp \
  -v "$FRONTEND_DIR:/src" -v "$VOLUME:/src/node_modules:ro" \
  --entrypoint sh "$IMAGE" -c 'cd /tmp && cp /src/scripts/og-image/og-image.mjs . && ln -s /app/node_modules node_modules && exec node og-image.mjs'

echo "Generada $FRONTEND_DIR/public/og.png"

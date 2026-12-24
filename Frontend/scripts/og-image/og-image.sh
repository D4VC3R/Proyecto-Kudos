#!/usr/bin/env bash
# Regenera public/og.png desde og-image.html. Uso (desde cualquier carpeta): Frontend/scripts/og-image/og-image.sh
# LinkedIn y otras redes guardan la imagen anterior hasta que se les pide que vuelvan a leer la página: tras publicar una
# nueva, hay que hacerlo en el Post Inspector de LinkedIn.
set -euo pipefail

FRONTEND_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
# shellcheck source=Frontend/scripts/playwright.sh
source "$FRONTEND_DIR/scripts/playwright.sh"

playwright_run -- 'exec node scripts/og-image/og-image.mjs'
echo "Generada $FRONTEND_DIR/public/og.png"

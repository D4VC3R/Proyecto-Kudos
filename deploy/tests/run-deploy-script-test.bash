#!/usr/bin/env bash
# Prueba del script de despliegue con "docker" y "git" falsos: comprueba qué órdenes lanza y qué
# deja en .deployed-tag sin tocar Docker, el repositorio ni producción. Se ejecuta en el CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SCRIPT="deploy.sh"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Que el entorno de quien lo lance no cambie dónde se guarda la etiqueta.
unset DEPLOYED_TAG_FILE KUDOS_TAG

export CALLS_LOG="$WORK/calls.log"
TAG_FILE="$WORK/repo/.deployed-tag"

# Repositorio falso: así no se toca el real y .deployed-tag cae en $WORK/repo.
mkdir -p "$WORK/repo/Backend" "$WORK/bin"
: > "$WORK/repo/Backend/.env.production"
cp "$ROOT/$SCRIPT" "$WORK/repo/$SCRIPT"

# Cada falso anota la llamada y sale bien; "docker image ls" no imprime nada.
for fake in docker git; do
    cat > "$WORK/bin/$fake" <<'EOF'
#!/usr/bin/env bash
echo "$(basename "$0") $*" >> "$CALLS_LOG"
exit 0
EOF
    chmod +x "$WORK/bin/$fake"
done

COMPOSE="compose -f compose.prod.yml --env-file .env.production"
API="ghcr.io/d4vc3r/kudos-api"
WEB="ghcr.io/d4vc3r/kudos-web"

fail() {
    echo "FALLO: $1: $2" >&2
    exit 1
}

run_case() {
    : > "$CALLS_LOG"
    (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" "./$SCRIPT" "$@") > /dev/null
}

assert_log_has() {
    grep -qF -- "$2" "$CALLS_LOG" || fail "$1" "falta en las llamadas: $2"
}

assert_log_lacks() {
    if grep -qF -- "$2" "$CALLS_LOG"; then
        fail "$1" "no debería estar en las llamadas: $2"
    fi
}

assert_tag_file() {
    local expected actual
    expected="$(printf 'current=%s\nprevious=%s' "$2" "$3")"
    actual="$(cat "$TAG_FILE")"
    [[ "$actual" == "$expected" ]] || fail "$1" "se esperaba current=$2 previous=$3 y hay: $actual"
}

export SKIP_PULL=1

# Sin etiqueta: construye aquí, migra y arranca, sin descargar ni tocar git.
run_case
assert_log_has sin_etiqueta "docker $COMPOSE build"
assert_log_has sin_etiqueta "run --rm app php artisan migrate --force"
assert_log_has sin_etiqueta "up -d --remove-orphans"
assert_log_has sin_etiqueta "docker tag $API:main kudos-api:latest"
assert_log_lacks sin_etiqueta " pull"
assert_log_lacks sin_etiqueta "git "
assert_tag_file sin_etiqueta main ""
echo "OK: sin_etiqueta"

# Con etiqueta: descarga las dos imágenes propias y no construye.
run_case abc1234
assert_log_has con_etiqueta "docker $COMPOSE pull app nginx"
assert_log_lacks con_etiqueta " build"
assert_log_has con_etiqueta "image inspect $API:abc1234 $WEB:abc1234"
assert_log_has con_etiqueta "docker tag $API:abc1234 kudos-api:latest"
assert_tag_file con_etiqueta abc1234 main
echo "OK: con_etiqueta"

# Un SHA completo se acorta a 7 caracteres.
run_case def5678aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
assert_log_has sha_completo "docker $COMPOSE pull app nginx"
assert_log_has sha_completo "image inspect $API:def5678 $WEB:def5678"
assert_log_has sha_completo "docker tag $API:def5678 kudos-api:latest"
assert_tag_file sha_completo def5678 abc1234
echo "OK: sha_completo"

# Desplegar la misma etiqueta otra vez no pisa la anterior.
run_case def5678
assert_tag_file misma_etiqueta def5678 abc1234
echo "OK: misma_etiqueta"

# Una etiqueta inválida se rechaza sin llamar a Docker y sin tocar .deployed-tag.
if run_case 'x;rm -rf'; then
    fail etiqueta_invalida "debería haber salido con error"
fi
[[ ! -s "$CALLS_LOG" ]] || fail etiqueta_invalida "ha llamado a docker o git: $(cat "$CALLS_LOG")"
assert_tag_file etiqueta_invalida def5678 abc1234
echo "OK: etiqueta_invalida"

# Sin SKIP_PULL, el git pull va antes de descargar las imágenes.
unset SKIP_PULL
run_case abc1234
assert_log_has con_git_pull "git pull --ff-only origin main"
git_line="$(grep -nF "git pull --ff-only origin main" "$CALLS_LOG" | head -n 1 | cut -d: -f1)"
pull_line="$(grep -nF "docker $COMPOSE pull app nginx" "$CALLS_LOG" | head -n 1 | cut -d: -f1)"
[[ -n "$pull_line" && "$git_line" -lt "$pull_line" ]] || fail con_git_pull "git pull no va antes de la descarga"
echo "OK: con_git_pull"

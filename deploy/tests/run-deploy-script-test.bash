#!/usr/bin/env bash
# Prueba del script de despliegue con "docker", "git", "curl" y la copia de la base de datos
# falsos: comprueba qué órdenes lanza y qué deja en .deployed-tag sin tocar Docker, el repositorio
# ni producción. Se ejecuta en el CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SCRIPT="deploy.sh"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Que el entorno de quien lo lance no cambie dónde se guarda la etiqueta ni el comportamiento
# de la copia y de la comprobación de salud. Sin esperas entre reintentos.
unset DEPLOYED_TAG_FILE KUDOS_TAG SKIP_BACKUP HEALTH_URL
export HEALTH_RETRIES=3 HEALTH_DELAY=0

export CALLS_LOG="$WORK/calls.log"
export OUT_LOG="$WORK/out.log"
# Etiqueta con la que se ha hecho el último "up -d": el curl falso la lee para simular un /up caído.
export RUNNING_TAG_FILE="$WORK/running-tag"
export CURL_COUNT_FILE="$WORK/curl-count"
TAG_FILE="$WORK/repo/.deployed-tag"

# Repositorio falso: así no se toca el real y .deployed-tag cae en $WORK/repo.
mkdir -p "$WORK/repo/Backend" "$WORK/repo/deploy" "$WORK/bin"
: > "$WORK/repo/Backend/.env.production"
cp "$ROOT/$SCRIPT" "$WORK/repo/$SCRIPT"

# git anota la llamada y sale bien.
cat > "$WORK/bin/git" <<'EOF'
#!/usr/bin/env bash
echo "$(basename "$0") $*" >> "$CALLS_LOG"
exit 0
EOF

# docker anota la llamada ("docker image ls" no imprime nada). FAKE_DOCKER_FAIL hace fallar las
# llamadas que contengan ese texto; "up -d" guarda la etiqueta que arranca.
cat > "$WORK/bin/docker" <<'EOF'
#!/usr/bin/env bash
echo "$(basename "$0") $*" >> "$CALLS_LOG"
if [[ -n "${FAKE_DOCKER_FAIL:-}" && "$*" == *"$FAKE_DOCKER_FAIL"* ]]; then
    exit 1
fi
if [[ "$*" == *"up -d"* ]]; then
    # FAKE_UP_FAIL_TAGS: etiquetas (separadas por espacios) con las que "up -d" falla sin arrancar.
    if [[ -n "${FAKE_UP_FAIL_TAGS:-}" && " $FAKE_UP_FAIL_TAGS " == *" ${KUDOS_TAG:-} "* ]]; then
        exit 1
    fi
    echo "${KUDOS_TAG:-}" > "$RUNNING_TAG_FILE"
fi
exit 0
EOF

# curl simula /up: cae si la etiqueta en marcha es FAKE_UNHEALTHY_TAG y falla las primeras
# FAKE_CURL_FAILS veces.
cat > "$WORK/bin/curl" <<'EOF'
#!/usr/bin/env bash
echo "$(basename "$0") $*" >> "$CALLS_LOG"
if [[ -n "${FAKE_UNHEALTHY_TAG:-}" && "$(cat "$RUNNING_TAG_FILE" 2>/dev/null)" == "$FAKE_UNHEALTHY_TAG" ]]; then
    exit 22
fi
count="$(cat "$CURL_COUNT_FILE")"
if (( count < ${FAKE_CURL_FAILS:-0} )); then
    echo $((count + 1)) > "$CURL_COUNT_FILE"
    exit 7
fi
exit 0
EOF

# La copia de la base de datos: anota la llamada y sale con FAKE_BACKUP_EXIT.
cat > "$WORK/repo/deploy/backup-db.sh" <<'EOF'
#!/usr/bin/env bash
echo "backup-db" >> "$CALLS_LOG"
exit "${FAKE_BACKUP_EXIT:-0}"
EOF
chmod +x "$WORK/bin/git" "$WORK/bin/docker" "$WORK/bin/curl" "$WORK/repo/deploy/backup-db.sh"

COMPOSE="compose -f compose.prod.yml --env-file .env.production"
API="ghcr.io/d4vc3r/kudos-api"
WEB="ghcr.io/d4vc3r/kudos-web"

fail() {
    echo "FALLO: $1: $2" >&2
    echo "--- salida del script ---" >&2
    cat "$OUT_LOG" >&2 2>/dev/null || true
    exit 1
}

run_case() {
    : > "$CALLS_LOG"
    echo 0 > "$CURL_COUNT_FILE"
    (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" "./$SCRIPT" "$@") > "$OUT_LOG" 2>&1
}

# Número de línea de la primera llamada que contiene el texto.
line_of() {
    { grep -nF -- "$1" "$CALLS_LOG" || true; } | head -n 1 | cut -d: -f1
}

assert_count() {
    local actual
    actual="$(grep -cF -- "$3" "$CALLS_LOG" || true)"
    [[ "$actual" == "$2" ]] || fail "$1" "se esperaban $2 llamadas con '$3' y hay $actual"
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

# La copia de la base de datos va antes de descargar las imágenes y de migrar.
run_case 1111111
copy_line="$(line_of backup-db)"
pull_line="$(line_of "pull app nginx")"
migrate_line="$(line_of "artisan migrate")"
[[ -n "$copy_line" && -n "$pull_line" && -n "$migrate_line" \
    && "$copy_line" -lt "$pull_line" && "$pull_line" -lt "$migrate_line" ]] \
    || fail copia_previa "el orden no es copia, descarga, migración ($copy_line, $pull_line, $migrate_line)"
assert_tag_file copia_previa 1111111 def5678
echo "OK: copia_previa"

# Si la copia falla no se cambia nada: ni descarga, ni migración, ni arranque.
export FAKE_BACKUP_EXIT=1
if run_case 2222222; then
    fail copia_falla "debería haber salido con error"
fi
unset FAKE_BACKUP_EXIT
assert_log_has copia_falla backup-db
assert_log_lacks copia_falla " pull"
assert_log_lacks copia_falla "artisan migrate"
assert_log_lacks copia_falla "up -d"
assert_tag_file copia_falla 1111111 def5678
echo "OK: copia_falla"

# Si la etiqueta no existe en GHCR, se para antes de migrar.
export FAKE_DOCKER_FAIL="image inspect"
if run_case 3333333; then
    fail etiqueta_inexistente "debería haber salido con error"
fi
unset FAKE_DOCKER_FAIL
assert_log_lacks etiqueta_inexistente "artisan migrate"
assert_log_lacks etiqueta_inexistente "up -d"
assert_tag_file etiqueta_inexistente 1111111 def5678
echo "OK: etiqueta_inexistente"

# /up tarda en responder: se reintenta y el despliegue sale bien.
export FAKE_CURL_FAILS=2
run_case 4444444
unset FAKE_CURL_FAILS
assert_count salud_reintenta 3 "curl "
assert_tag_file salud_reintenta 4444444 1111111
echo "OK: salud_reintenta"

# Si /up no responde con la versión nueva, vuelve a la que estaba en marcha, avisa y sale con error.
export FAKE_UNHEALTHY_TAG=5555555
if run_case 5555555; then
    fail salud_falla_vuelve_atras "debería haber salido con error"
fi
unset FAKE_UNHEALTHY_TAG
assert_log_has salud_falla_vuelve_atras "artisan migrate"
new_line="$(line_of "docker tag $API:5555555 kudos-api:latest")"
old_line="$(line_of "docker tag $API:4444444 kudos-api:latest")"
[[ -n "$new_line" && -n "$old_line" && "$new_line" -lt "$old_line" ]] \
    || fail salud_falla_vuelve_atras "no se vuelve a la imagen anterior después de la nueva"
assert_count salud_falla_vuelve_atras 2 "up -d --remove-orphans"
[[ "$(cat "$RUNNING_TAG_FILE")" == "4444444" ]] \
    || fail salud_falla_vuelve_atras "no queda en marcha la etiqueta anterior"
assert_tag_file salud_falla_vuelve_atras 4444444 1111111
grep -qF "NO se han deshecho" "$OUT_LOG" || fail salud_falla_vuelve_atras "falta el aviso de migraciones"
echo "OK: salud_falla_vuelve_atras"

# Si la versión que falla es la que ya estaba en marcha, no hay a qué volver.
export FAKE_UNHEALTHY_TAG=4444444
if run_case 4444444; then
    fail salud_falla_sin_anterior "debería haber salido con error"
fi
unset FAKE_UNHEALTHY_TAG
assert_count salud_falla_sin_anterior 1 "up -d"
assert_tag_file salud_falla_sin_anterior 4444444 1111111
echo "OK: salud_falla_sin_anterior"

# Si "up -d" falla con la versión nueva (no llega a haber /up), vuelve a la que estaba en marcha.
export FAKE_UP_FAIL_TAGS=6666666
if run_case 6666666; then
    fail up_falla_vuelve_atras "debería haber salido con error"
fi
unset FAKE_UP_FAIL_TAGS
assert_count up_falla_vuelve_atras 2 "up -d --remove-orphans"
new_line="$(line_of "docker tag $API:6666666 kudos-api:latest")"
old_line="$(line_of "docker tag $API:4444444 kudos-api:latest")"
[[ -n "$new_line" && -n "$old_line" && "$new_line" -lt "$old_line" ]] \
    || fail up_falla_vuelve_atras "no se vuelve a la imagen anterior después del fallo"
[[ "$(cat "$RUNNING_TAG_FILE")" == "4444444" ]] \
    || fail up_falla_vuelve_atras "no queda en marcha la etiqueta anterior"
assert_tag_file up_falla_vuelve_atras 4444444 1111111
grep -qF "NO se han deshecho" "$OUT_LOG" || fail up_falla_vuelve_atras "falta el aviso de migraciones"
echo "OK: up_falla_vuelve_atras"

# Si la vuelta atrás también falla, lo dice, sale con error y no reintenta.
export FAKE_UP_FAIL_TAGS="6666666 4444444"
if run_case 6666666; then
    fail vuelta_atras_falla "debería haber salido con error"
fi
unset FAKE_UP_FAIL_TAGS
assert_count vuelta_atras_falla 2 "up -d --remove-orphans"
grep -qF "La vuelta atrás a 4444444 ha fallado" "$OUT_LOG" || fail vuelta_atras_falla "falta el aviso de que la vuelta atrás ha fallado"
assert_tag_file vuelta_atras_falla 4444444 1111111
echo "OK: vuelta_atras_falla"

# Si fallan las migraciones, kudos-api:latest no se mueve a la versión nueva y no se arranca nada.
export FAKE_DOCKER_FAIL="artisan migrate"
if run_case 7777777; then
    fail migracion_falla "debería haber salido con error"
fi
unset FAKE_DOCKER_FAIL
assert_log_lacks migracion_falla "docker tag $API:7777777 kudos-api:latest"
assert_log_lacks migracion_falla "up -d"
assert_tag_file migracion_falla 4444444 1111111
echo "OK: migracion_falla"

# El primer despliegue no tiene base de datos que copiar.
export SKIP_BACKUP=1
run_case
unset SKIP_BACKUP
assert_log_lacks sin_copia_primer_despliegue backup-db
assert_log_has sin_copia_primer_despliegue "docker $COMPOSE build"
echo "OK: sin_copia_primer_despliegue"

# Sin SKIP_PULL, el git pull va antes de descargar las imágenes.
unset SKIP_PULL
run_case abc1234
assert_log_has con_git_pull "git pull --ff-only origin main"
git_line="$(grep -nF "git pull --ff-only origin main" "$CALLS_LOG" | head -n 1 | cut -d: -f1)"
pull_line="$(grep -nF "docker $COMPOSE pull app nginx" "$CALLS_LOG" | head -n 1 | cut -d: -f1)"
[[ -n "$pull_line" && "$git_line" -lt "$pull_line" ]] || fail con_git_pull "git pull no va antes de la descarga"
echo "OK: con_git_pull"

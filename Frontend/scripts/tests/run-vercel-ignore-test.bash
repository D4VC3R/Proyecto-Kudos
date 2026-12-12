#!/usr/bin/env bash
# Prueba del "Ignored Build Step" de Vercel (scripts/vercel-ignore-build.sh) sobre repositorios
# de mentira: reproduce el clon superficial de Vercel (git clone --depth=10 de la rama) y las
# variables VERCEL_* que le llegan, sin red ni cuenta de Vercel. Se ejecuta en el CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
SCRIPT="$ROOT/Frontend/scripts/vercel-ignore-build.sh"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Que la configuración de git de quien lo lance no influya, y que los commits no la necesiten.
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
export GIT_AUTHOR_NAME=Prueba GIT_AUTHOR_EMAIL=prueba@example.com
export GIT_COMMITTER_NAME=Prueba GIT_COMMITTER_EMAIL=prueba@example.com
unset VERCEL_ENV VERCEL_GIT_PROVIDER VERCEL_GIT_REPO_OWNER VERCEL_GIT_REPO_SLUG

UPSTREAM="$WORK/upstream"
failures=0

# commit <ruta> [n]: n commits que cambian la ruta (relativa a la raíz del repositorio).
commit() {
    local path="$1" n="${2:-1}" i
    for ((i = 0; i < n; i++)); do
        mkdir -p "$UPSTREAM/$(dirname "$path")"
        echo "$RANDOM $i" >> "$UPSTREAM/$path"
        git -C "$UPSTREAM" add -A
        git -C "$UPSTREAM" commit --quiet -m "cambio en $path"
    done
}

branch() {
    git -C "$UPSTREAM" checkout --quiet -b "$1" main
}

# expect <código> <rama> <descripción> [VAR=valor...]: clona la rama como Vercel y ejecuta el
# script en Frontend/ con las variables dadas. Con SIN_ORIGIN=1 quita el remoto del clon.
expect() {
    local want="$1" ref="$2" desc="$3"
    shift 3
    local clone="$WORK/clone-$ref" got output line
    rm -rf "$clone"
    git clone --quiet --depth=10 --branch "$ref" "file://$UPSTREAM" "$clone"
    if [[ " $* " == *" SIN_ORIGIN=1 "* ]]; then
        git -C "$clone" remote remove origin
    fi
    set +e
    output="$(cd "$clone/Frontend" && env "$@" bash "$SCRIPT" 2>&1)"
    got=$?
    set -e
    if [[ "$got" == "$want" ]]; then
        echo "ok   $desc (sale con $got)"
    else
        echo "FALLA $desc: esperaba $want y sale con $got"
        while IFS= read -r line; do echo "      $line"; done <<< "$output"
        failures=$((failures + 1))
    fi
}

git init --quiet -b main "$UPSTREAM"
commit Frontend/src/app.js
commit docs/frontend/arquitectura.md

branch frontend-y-docs
commit Frontend/src/app.js
commit docs/frontend/arquitectura.md

branch solo-docs
commit docs/frontend/arquitectura.md 2

branch frontend-largo
commit Frontend/src/app.js
commit docs/frontend/arquitectura.md 11

branch docs-largo
commit docs/frontend/arquitectura.md 12

# main avanza con un cambio del frontend después de abrir solo-docs y docs-largo.
git -C "$UPSTREAM" checkout --quiet main
commit Frontend/src/otro.js

expect 1 frontend-y-docs "cambio en Frontend/ y último commit de docs/: se construye"
expect 0 solo-docs "solo docs/, aunque main haya cambiado Frontend/ después: se cancela"
expect 1 solo-docs "producción: siempre se construye" VERCEL_ENV=production
expect 1 frontend-largo "más commits que el clon, con cambio en Frontend/: se construye"
expect 1 docs-largo "más commits que el clon y main con cambios en Frontend/: se construye de más"

# Sin el remoto del clon, la URL pública de GitHub, redirigida al repositorio de prueba (git no
# quita el .git final de una ruta local, de ahí el enlace).
ln -s upstream "$WORK/upstream.git"
github_a_local=(GIT_CONFIG_COUNT=1 "GIT_CONFIG_KEY_0=url.file://$WORK/.insteadOf"
    GIT_CONFIG_VALUE_0=https://github.com/kudos/ VERCEL_GIT_PROVIDER=github
    VERCEL_GIT_REPO_OWNER=kudos VERCEL_GIT_REPO_SLUG=upstream)
expect 0 solo-docs "sin origin, por la URL de GitHub: solo docs/ se cancela" SIN_ORIGIN=1 "${github_a_local[@]}"
expect 1 frontend-y-docs "sin origin, por la URL de GitHub: Frontend/ se construye" SIN_ORIGIN=1 "${github_a_local[@]}"
expect 1 solo-docs "sin forma de traer main: se construye" SIN_ORIGIN=1

if ((failures > 0)); then
    echo "$failures casos fallan"
    exit 1
fi
echo "Todos los casos pasan"

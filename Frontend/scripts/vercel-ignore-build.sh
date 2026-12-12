#!/usr/bin/env bash
# "Ignored Build Step" de Vercel (el ignoreCommand de vercel.json): decide si se construye la
# vista previa de una rama. Vercel lo ejecuta en la Root Directory (Frontend/), sobre un clon
# superficial (git clone --depth=10) de la rama, y mira el código de salida: con 1 construye y
# con 0 cancela el despliegue ("Canceled by Ignored Build Step").
#
# Compara la rama con main desde el punto en que salió de ella, no solo el último commit: un PR
# que cambia Frontend/ y termina con un commit de documentación también tiene vista previa.
# VERCEL_GIT_PREVIOUS_SHA no sirve, porque va vacía en el primer despliegue de cada rama, que en
# este flujo suele ser el único (todos los commits del PR llegan en un mismo push).
#
# Ante cualquier duda (no se puede traer main, git falla) sale con 1: es mejor una vista previa
# de más que un PR del frontend sin ella.
set -uo pipefail

BASE_BRANCH=main
# main avanza mientras la rama está abierta: con 50 commits sobra para encontrar el punto de
# partida de cualquier PR, y el clon sigue siendo pequeño.
BASE_DEPTH=50

build() {
    echo "Ignored Build Step: $1 -> se construye."
    exit 1
}

# Producción solo llega por el deploy hook, al final de un despliegue: siempre se construye.
if [[ "${VERCEL_ENV:-}" == production ]]; then
    build "entorno de producción"
fi

# El clon superficial solo trae la rama. Se prueba con el remoto del clon y, si no existe o no
# responde, con la URL pública del repositorio que dan las variables de Vercel.
remotes=()
if git remote get-url origin > /dev/null 2>&1; then
    remotes+=(origin)
fi
if [[ "${VERCEL_GIT_PROVIDER:-}" == github && -n "${VERCEL_GIT_REPO_OWNER:-}" && -n "${VERCEL_GIT_REPO_SLUG:-}" ]]; then
    remotes+=("https://github.com/$VERCEL_GIT_REPO_OWNER/$VERCEL_GIT_REPO_SLUG.git")
fi

base_tip=""
for remote in "${remotes[@]}"; do
    # Sin preguntar credenciales y con un límite de tiempo: un fetch colgado bloquearía el build.
    if GIT_TERMINAL_PROMPT=0 timeout 60 git fetch --quiet --no-tags --depth="$BASE_DEPTH" \
        "$remote" "$BASE_BRANCH" 2> /dev/null; then
        base_tip="$(git rev-parse FETCH_HEAD)"
        break
    fi
done
if [[ -z "$base_tip" ]]; then
    build "no se ha podido traer $BASE_BRANCH"
fi

# El punto de partida de la rama, para no contar los cambios que entraron después en main. Si la
# rama tiene más commits de los que trae el clon, no se encuentra y se compara con la punta de
# main: puede construir de más (si main cambió Frontend/ entretanto), pero nunca de menos.
if base="$(git merge-base "$base_tip" HEAD 2> /dev/null)"; then
    against="al punto de partida en $BASE_BRANCH (${base:0:7})"
else
    base="$base_tip"
    against="a la punta de $BASE_BRANCH (${base:0:7}), sin punto de partida en el clon"
fi

git diff --quiet "$base" HEAD -- .
status=$?
case "$status" in
    0)
        echo "Ignored Build Step: sin cambios en Frontend/ respecto $against -> se cancela."
        exit 0
        ;;
    1) build "hay cambios en Frontend/ respecto $against" ;;
    *) build "git diff ha fallado (código $status)" ;;
esac

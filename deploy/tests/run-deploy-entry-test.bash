#!/usr/bin/env bash
# Prueba del script de entrada SSH del despliegue con un script de despliegue falso: comprueba que
# solo pasa un SHA corto y que ignora SKIP_PULL y SKIP_BACKUP, sin tocar Docker ni producción.
# Se ejecuta en el CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

unset SSH_ORIGINAL_COMMAND SKIP_PULL SKIP_BACKUP

export CALLS_LOG="$WORK/calls.log"

# Repositorio falso con una copia del script de entrada y un despliegue que solo anota cómo lo llaman.
mkdir -p "$WORK/repo/deploy"
cp "$ROOT/deploy/deploy-entry.sh" "$WORK/repo/deploy/deploy-entry.sh"
cat > "$WORK/repo/deploy.sh" <<'EOF'
#!/usr/bin/env bash
echo "args=$* SKIP_PULL=${SKIP_PULL:-} SKIP_BACKUP=${SKIP_BACKUP:-}" >> "$CALLS_LOG"
EOF
chmod +x "$WORK/repo/deploy/deploy-entry.sh" "$WORK/repo/deploy.sh"

fail() {
    echo "FALLO: $1: $2" >&2
    exit 1
}

run_case() {
    : > "$CALLS_LOG"
    SSH_ORIGINAL_COMMAND="$1" "$WORK/repo/deploy/deploy-entry.sh" > /dev/null 2>&1
}

# Un SHA corto llega al despliegue como única etiqueta.
run_case abc1234
[[ "$(cat "$CALLS_LOG")" == "args=abc1234 SKIP_PULL= SKIP_BACKUP=" ]] \
    || fail sha_corto_valido "llamada inesperada: $(cat "$CALLS_LOG")"
echo "OK: sha_corto_valido"

# El entorno de la sesión no puede saltarse el git pull ni la copia.
export SKIP_PULL=1 SKIP_BACKUP=1
run_case abc1234
unset SKIP_PULL SKIP_BACKUP
[[ "$(cat "$CALLS_LOG")" == "args=abc1234 SKIP_PULL= SKIP_BACKUP=" ]] \
    || fail ignora_variables "llamada inesperada: $(cat "$CALLS_LOG")"
echo "OK: ignora_variables"

# Todo lo que no sea un SHA corto se rechaza sin llegar al despliegue.
for invalid in '' main ABC1234 abc123 "$(printf 'a%.0s' {1..40})" 'abc1234; rm -rf /'; do
    if run_case "$invalid"; then
        fail rechaza_invalidas "debería haber rechazado: '$invalid'"
    fi
    [[ ! -s "$CALLS_LOG" ]] || fail rechaza_invalidas "ha llamado al despliegue con: '$invalid'"
done
echo "OK: rechaza_invalidas"

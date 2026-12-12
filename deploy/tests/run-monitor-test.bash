#!/usr/bin/env bash
# Prueba del script de vigilancia con "docker", "df" y "curl" falsos y un /proc/meminfo de mentira:
# comprueba cuándo avisa y qué estado guarda, sin tocar Docker ni enviar nada a ntfy. Se ejecuta
# en el CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Que la configuración de quien lo lance no cambie los umbrales ni el destino de los avisos.
unset NTFY_SERVER MONITOR_DRY_RUN COMPOSE_PROJECT DISK_WARN_PCT DISK_ALARM_PCT MEM_WARN_MB \
    MEM_ALARM_MB OOM_WINDOW_SECONDS JOB_MAX_AGE_DEFAULT_MIN JOB_MAX_AGE_CATALOG_MIN
export NTFY_TOPIC=topic-de-prueba
export MONITOR_ENV_FILE="$WORK/no-existe.env"
export MONITOR_STATE_DIR="$WORK/state"
export MEMINFO_FILE="$WORK/meminfo"
export FAKE="$WORK/fake"
export CALLS_LOG="$WORK/calls.log"
mkdir -p "$WORK/bin" "$FAKE/df" "$FAKE/health"

# docker: la raíz de Docker, los eventos OOM, la salud de cada contenedor y la consulta a jobs salen
# de ficheros de $FAKE; si falta el de un contenedor, "inspect" falla como si no existiera.
cat > "$WORK/bin/docker" <<'EOF'
#!/usr/bin/env bash
case "$1" in
    info) echo /var/lib/docker ;;
    events) cat "$FAKE/oom" ;;
    inspect) cat "$FAKE/health/${*: -1}" 2>/dev/null || exit 1 ;;
    exec)
        cat > /dev/null
        [[ -f "$FAKE/jobs-fail" ]] && exit 1
        cat "$FAKE/jobs"
        ;;
esac
EOF

# df: el porcentaje de cada ruta sale de $FAKE/df (la ruta con / cambiadas por _); el punto de
# montaje es el de $FAKE/df/<ruta>.mount o, si no existe, la propia ruta.
cat > "$WORK/bin/df" <<'EOF'
#!/usr/bin/env bash
path="${*: -1}"
file="$FAKE/df/${path//\//_}"
mount="$(cat "$file.mount" 2>/dev/null || echo "$path")"
echo "Filesystem 1024-blocks Used Available Capacity Mounted on"
echo "/dev/sda1 1000 500 500 $(cat "$file")% $mount"
EOF

# curl: anota el cuerpo y la URL del aviso; sale con $FAKE/curl-exit (0 si no existe).
cat > "$WORK/bin/curl" <<'EOF'
#!/usr/bin/env bash
args=("$@")
for ((i = 0; i < ${#args[@]}; i++)); do
    [[ "${args[i]}" == "--data-binary" ]] && body="${args[i + 1]}"
done
echo "${args[-1]} | $body" >> "$CALLS_LOG"
exit "$(cat "$FAKE/curl-exit" 2>/dev/null || echo 0)"
EOF
chmod +x "$WORK/bin/docker" "$WORK/bin/df" "$WORK/bin/curl"
export PATH="$WORK/bin:$PATH"

# Estado sano: discos al 40 %, 2 GB libres, sin OOM, contenedores sanos y colas al día.
healthy() {
    echo 40 > "$FAKE/df/_"
    echo 40 > "$FAKE/df/_var_lib_docker"
    echo / > "$FAKE/df/_var_lib_docker.mount"
    echo "MemAvailable:    2097152 kB" > "$MEMINFO_FILE"
    : > "$FAKE/oom"
    for service in nginx postgres redis; do
        echo "running healthy" > "$FAKE/health/kudos-$service-1"
    done
    : > "$FAKE/jobs"
    rm -f "$FAKE/jobs-fail" "$FAKE/curl-exit"
}

fail() {
    echo "FALLO: $1: $2" >&2
    exit 1
}

run() {
    : > "$CALLS_LOG"
    "$ROOT/deploy/monitor.sh" > /dev/null 2>&1
}

# Comprueba que el último run ha enviado exactamente estos avisos (uno por línea, en orden).
expect_calls() {
    local name="$1" expected="$2" actual
    actual="$(cat "$CALLS_LOG")"
    [[ "$actual" == "$expected" ]] || fail "$name" "avisos inesperados:
--- esperados
$expected
--- enviados
$actual"
}

URL="https://ntfy.sh/topic-de-prueba"
HOST="$(hostname)"

# Todo sano desde el principio: no avisa de nada.
healthy
run
expect_calls todo_sano ""
echo "OK: todo_sano"

# El disco pasa del 80 %: avisa una vez, no repite mientras siga igual, avisa al subir de nivel
# y al resolverse.
echo 85 > "$FAKE/df/_"
run
expect_calls disco_aviso "$URL | $HOST: disco / al 85 %"
run
expect_calls disco_sin_repetir ""
echo 93 > "$FAKE/df/_"
run
expect_calls disco_alarma "$URL | $HOST: disco / al 93 %"
echo 50 > "$FAKE/df/_"
run
expect_calls disco_resuelto "$URL | $HOST: disco / al 50 %"
echo "OK: disco"

# La raíz de Docker en otro sistema de ficheros se comprueba aparte.
echo /var/lib/docker > "$FAKE/df/_var_lib_docker.mount"
echo 91 > "$FAKE/df/_var_lib_docker"
run
expect_calls disco_docker "$URL | $HOST: disco /var/lib/docker al 91 %"
healthy
run
echo "OK: disco_docker"

# Poca memoria disponible.
echo "MemAvailable:     204800 kB" > "$MEMINFO_FILE"
run
expect_calls memoria_alarma "$URL | $HOST: memoria disponible: 200 MB"
healthy
run
expect_calls memoria_resuelta "$URL | $HOST: memoria disponible: 2048 MB"
echo "OK: memoria"

# Un OOM avisa una vez aunque siga en la ventana, y al salir de ella no avisa de nada.
printf 'kudos-worker-1\nkudos-worker-1\nkudos-app-1\n' > "$FAKE/oom"
run
expect_calls oom_aviso "$URL | $HOST: contenedor matado por falta de memoria: kudos-app-1, kudos-worker-1"
run
expect_calls oom_sin_repetir ""
: > "$FAKE/oom"
run
expect_calls oom_sin_resuelto ""
echo "OK: oom"

# Un contenedor que no está sano o no existe avisa; uno recién arrancado no cambia nada.
echo "running unhealthy" > "$FAKE/health/kudos-postgres-1"
rm "$FAKE/health/kudos-redis-1"
run
expect_calls salud_alarma "$URL | $HOST: kudos-postgres-1: running unhealthy
$URL | $HOST: kudos-redis-1 no existe"
echo "running starting" > "$FAKE/health/kudos-postgres-1"
echo "running starting" > "$FAKE/health/kudos-redis-1"
run
expect_calls salud_arrancando ""
healthy
run
expect_calls salud_resuelta "$URL | $HOST: kudos-postgres-1 vuelve a estar sano
$URL | $HOST: kudos-redis-1 vuelve a estar sano"
echo "OK: salud"

# La cola default avisa a los 15 minutos; catalog tolera horas.
printf 'default 1200\ncatalog 7200\n' > "$FAKE/jobs"
run
expect_calls cola_default "$URL | $HOST: cola default: el job más viejo lleva 20 min esperando"
printf 'catalog 50000\n' > "$FAKE/jobs"
run
expect_calls cola_catalog "$URL | $HOST: cola default: el job más viejo lleva 0 min esperando
$URL | $HOST: cola catalog: el job más viejo lleva 833 min esperando"
# Si no se puede consultar, se mantiene el estado anterior.
touch "$FAKE/jobs-fail"
run
expect_calls cola_sin_consulta ""
healthy
run
echo "OK: colas"

# Si ntfy no responde, el estado no se guarda y el aviso se reintenta en la siguiente ejecución.
echo 95 > "$FAKE/df/_"
echo 7 > "$FAKE/curl-exit"
run
expect_calls ntfy_caido "$URL | $HOST: disco / al 95 %"
rm "$FAKE/curl-exit"
run
expect_calls ntfy_reintento "$URL | $HOST: disco / al 95 %"
run
expect_calls ntfy_sin_repetir ""
echo "OK: reintento"

# En seco imprime el aviso sin enviarlo ni guardar el estado, aunque falte el topic.
echo 95 > "$FAKE/df/_"
rm -rf "$MONITOR_STATE_DIR"
: > "$CALLS_LOG"
output="$(MONITOR_DRY_RUN=1 NTFY_TOPIC="" "$ROOT/deploy/monitor.sh")"
expect_calls en_seco ""
[[ "$output" == *"DRY-RUN [Kudos: alarma] disco / al 95 %"* ]] || fail en_seco "salida inesperada: $output"
[[ ! -e "$MONITOR_STATE_DIR/disk_" ]] || fail en_seco "ha guardado el estado"
healthy
echo "OK: en_seco"

# Sin topic no hace nada y sale con error.
if NTFY_TOPIC="" run; then
    fail sin_topic "debería haber fallado"
fi
expect_calls sin_topic ""
echo "OK: sin_topic"

# El topic y los umbrales se leen del fichero de configuración.
healthy
rm -rf "$MONITOR_STATE_DIR"
printf 'NTFY_TOPIC=del-fichero\nNTFY_SERVER=https://ntfy.example\nDISK_WARN_PCT=30\n' > "$WORK/monitor.env"
MONITOR_ENV_FILE="$WORK/monitor.env" NTFY_TOPIC="" run
expect_calls fichero_config "https://ntfy.example/del-fichero | $HOST: disco / al 40 %"
echo "OK: fichero_config"

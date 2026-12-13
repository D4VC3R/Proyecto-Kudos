#!/usr/bin/env bash
# Prueba de scripts/perf/measure.sh con el puerto 5174 del host ocupado, como cuando está levantado el servidor
# de desarrollo: en todos los modos tiene que medir sin chocar con él. Un "docker" falso hace de contenedor: con
# la red del host ve los puertos del host, con una red propia solo llega al host por host.docker.internal y, con
# la de otro contenedor, a lo de ese contenedor. La API de desarrollo es un servidor HTTP de prueba con /up. Sin
# Docker ni navegador; se ejecuta en el CI.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
SCRIPT="$ROOT/Frontend/scripts/perf/measure.sh"
WORK="$(mktemp -d)"
PIDS=()
cleanup() {
    if ((${#PIDS[@]})); then kill "${PIDS[@]}" 2>/dev/null || true; fi
    rm -rf "$WORK"
}
trap cleanup EXIT
unset KUDOS_PERF_SAIL_URL

export CALLS_LOG="$WORK/calls.log"
mkdir -p "$WORK/bin" "$WORK/api"

cat > "$WORK/bin/docker" <<'EOF'
#!/usr/bin/env bash
# compose: la API de los E2E ya está en marcha. image inspect: la imagen ya existe.
if [ "$1" = compose ]; then
    [[ " $* " == *" ps "* ]] && echo api-e2e
    exit 0
fi
[ "$1" = image ] && exit 0
[ "$1" = run ] || { echo "docker falso: no se esperaba docker $*" >&2; exit 1; }
shift
echo "run $*" >> "$CALLS_LOG"
network="" add_host="" api_url="" app_url="" out=""
while [ "$#" -gt 0 ]; do
    case "$1" in
        --network) network="$2"; shift ;;
        --add-host) add_host="$2"; shift ;;
        --api-url) api_url="$2"; shift ;;
        --app-url) app_url="$2"; shift ;;
        -v) [[ "$2" == *:/out ]] && out="${2%:/out}"; shift ;;
    esac
    shift
done
# Lo que hace measure.mjs antes de servir la SPA: si el puerto ya responde en su red, se para.
case "$network" in
    host)
        if curl -fsS -o /dev/null "$app_url/"; then
            echo "measure: $app_url ya responde antes de arrancar vite preview" >&2
            exit 2
        fi
        reach=(curl -fsS -o /dev/null) ;;
    bridge)
        # Red propia: su localhost está libre, y el host solo se alcanza por host.docker.internal si se añade.
        case "$api_url" in
            http://localhost* | http://127.0.0.1*)
                echo "measure: la API $api_url es el propio contenedor" >&2
                exit 2 ;;
        esac
        reach=(curl -fsS -o /dev/null)
        if [ "$add_host" = host.docker.internal:host-gateway ]; then
            reach+=(--connect-to host.docker.internal::127.0.0.1:)
        fi ;;
    container:api-e2e) reach=(true) ;;
    *) echo "docker falso: red inesperada $network" >&2; exit 1 ;;
esac
if ! "${reach[@]}" "$api_url/up"; then
    echo "measure: la API no responde en $api_url desde el contenedor" >&2
    exit 2
fi
echo "medición de prueba" > "$out/medicion-prueba.md"
EOF
chmod +x "$WORK/bin/docker"
export PATH="$WORK/bin:$PATH"

# El 5174 del host, ocupado: si el servidor de desarrollo no está levantado, lo ocupa un servidor de prueba.
if ! curl -fs -o /dev/null http://localhost:5174/; then
    python3 -m http.server 5174 --bind 127.0.0.1 --directory "$WORK" > /dev/null 2>&1 &
    PIDS+=($!)
fi
# La API de desarrollo de prueba, en un puerto libre del host.
API_PORT="$(python3 -c 'import socket; s = socket.socket(); s.bind(("127.0.0.1", 0)); print(s.getsockname()[1])')"
touch "$WORK/api/up"
python3 -m http.server "$API_PORT" --bind 127.0.0.1 --directory "$WORK/api" > /dev/null 2>&1 &
PIDS+=($!)
for _ in $(seq 50); do
    if curl -fs -o /dev/null http://localhost:5174/ && curl -fs -o /dev/null "http://127.0.0.1:$API_PORT/up"; then break; fi
    sleep 0.1
done
curl -fsS -o /dev/null http://localhost:5174/ || { echo "No se pudo ocupar el 5174"; exit 1; }

failures=0
# expect <descripción> <argumentos de measure.sh>...: mide sin fallar, sin la red del host y, salvo con la API de
# los E2E, sirviendo la SPA en el origen que admite el CORS de la API de desarrollo.
expect() {
    local desc="$1" output got
    shift
    : > "$CALLS_LOG"
    rm -rf "$WORK/out"
    set +e
    output="$(KUDOS_PERF_SAIL_URL="http://localhost:$API_PORT" bash "$SCRIPT" --mode cls --routes / --out "$WORK/out" "$@" 2>&1)"
    got=$?
    set -e
    if [ "$got" != 0 ] || [ ! -f "$WORK/out/medicion-prueba.md" ]; then
        echo "FALLA: $desc (código $got)"
        echo "    ${output//$'\n'/$'\n'    }"
        failures=$((failures + 1))
    elif grep -q -- '--network host' "$CALLS_LOG"; then
        echo "FALLA: $desc (usa la red del host)"
        failures=$((failures + 1))
    elif ! grep -q -- '--network container:' "$CALLS_LOG" && ! grep -q -- '--app-url http://localhost:5174 ' "$CALLS_LOG"; then
        echo "FALLA: $desc (la SPA no se sirve en http://localhost:5174)"
        failures=$((failures + 1))
    else
        echo "ok: $desc"
    fi
}

expect "sail"
expect "sail con --compare" --compare HEAD
expect "una URL con localhost" --api "http://localhost:$API_PORT"
expect "una URL con 127.0.0.1 y --compare" --api "http://127.0.0.1:$API_PORT/" --compare HEAD
expect "e2e" --api e2e
expect "e2e con --auth y --compare" --auth --compare HEAD

if ((failures > 0)); then
    echo "$failures casos fallan"
    exit 1
fi
echo "Todos los casos pasan"

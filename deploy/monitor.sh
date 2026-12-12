#!/usr/bin/env bash
# Vigilancia del VPS de Kudos: disco, memoria, contenedores matados por falta de memoria, salud de
# nginx, postgres y redis, y antigüedad de la cola. Avisa por ntfy solo cuando cambia el estado de
# una comprobación, así que cada problema llega una vez al aparecer y otra al resolverse.
#
# Pensado para cron del usuario que despliega (no root), cada 5 minutos:
#   */5 * * * * $HOME/apps/kudos/deploy/monitor.sh >> $HOME/backups/kudos/monitor.log 2>&1
#
# La configuración (el topic de ntfy, que hace de contraseña) va en un fichero fuera del
# repositorio, por defecto ~/.config/kudos/monitor.env; la plantilla es deploy/monitor.env.example.
# Con MONITOR_DRY_RUN=1 imprime los avisos en vez de enviarlos y no guarda el estado.
set -euo pipefail

MONITOR_ENV_FILE="${MONITOR_ENV_FILE:-$HOME/.config/kudos/monitor.env}"
if [[ -f "$MONITOR_ENV_FILE" ]]; then
    # shellcheck source=/dev/null
    source "$MONITOR_ENV_FILE"
fi

NTFY_SERVER="${NTFY_SERVER:-https://ntfy.sh}"
NTFY_TOPIC="${NTFY_TOPIC:-}"
MONITOR_DRY_RUN="${MONITOR_DRY_RUN:-0}"
MONITOR_STATE_DIR="${MONITOR_STATE_DIR:-$HOME/.local/state/kudos-monitor}"
COMPOSE_PROJECT="${COMPOSE_PROJECT:-kudos}"
DISK_WARN_PCT="${DISK_WARN_PCT:-80}"
DISK_ALARM_PCT="${DISK_ALARM_PCT:-90}"
MEM_WARN_MB="${MEM_WARN_MB:-512}"
MEM_ALARM_MB="${MEM_ALARM_MB:-256}"
# Ventana de docker events: un minuto más que el intervalo del cron; un evento visto dos veces no
# avisa dos veces porque el estado no cambia.
OOM_WINDOW_SECONDS="${OOM_WINDOW_SECONDS:-360}"
CGROUP_ROOT="${CGROUP_ROOT:-/sys/fs/cgroup}"
# Tope de cada llamada a Docker: si el daemon se cuelga, el script termina antes del siguiente cron.
DOCKER_TIMEOUT="${DOCKER_TIMEOUT:-30}"
# Los mismos márgenes que kudos.health.queue_max_age_minutes (Backend/config/kudos.php), con los que
# GET /api/health responde 503: si cambias uno, cambia el otro.
JOB_MAX_AGE_DEFAULT_MIN="${JOB_MAX_AGE_DEFAULT_MIN:-15}"
JOB_MAX_AGE_CATALOG_MIN="${JOB_MAX_AGE_CATALOG_MIN:-720}"
MEMINFO_FILE="${MEMINFO_FILE:-/proc/meminfo}"

if [[ -z "$NTFY_TOPIC" && "$MONITOR_DRY_RUN" != "1" ]]; then
    echo "$(date -Is) ERROR falta NTFY_TOPIC en $MONITOR_ENV_FILE (plantilla: deploy/monitor.env.example)" >&2
    exit 1
fi

mkdir -p "$MONITOR_STATE_DIR"
chmod 700 "$MONITOR_STATE_DIR"

# Que dos ejecuciones no se solapen si Docker tarda en responder: avisarían dos veces.
exec 9> "$MONITOR_STATE_DIR/.lock"
if ! flock -n 9; then
    echo "$(date -Is) la ejecución anterior sigue en marcha; se salta esta" >&2
    exit 0
fi

host="$(hostname)"

# Envía un aviso a ntfy. El título va en ASCII porque las cabeceras HTTP no admiten UTF-8; el texto
# con acentos va en el cuerpo.
notify() {
    local level="$1" message="$2" title priority tags
    case "$level" in
        alarm) title="Kudos: alarma"; priority=5; tags="rotating_light" ;;
        warn) title="Kudos: aviso"; priority=4; tags="warning" ;;
        *) title="Kudos: resuelto"; priority=2; tags="white_check_mark" ;;
    esac

    if [[ "$MONITOR_DRY_RUN" == "1" ]]; then
        echo "$(date -Is) DRY-RUN [$title] $message"
        return 0
    fi

    curl -fsS --max-time 10 -o /dev/null \
        -H "Title: $title" -H "Priority: $priority" -H "Tags: $tags" \
        --data-binary "$host: $message" "$NTFY_SERVER/$NTFY_TOPIC"
}

# Registra el resultado de una comprobación y avisa si su nivel ha cambiado. Niveles: ok, warn,
# alarm y unknown (no se ha podido comprobar: se deja el estado anterior para no avisar de un
# problema que puede no existir). Si el aviso no sale, el estado no se guarda y se reintenta en la
# siguiente ejecución.
report() {
    local key="$1" level="$2" message="$3" state_file previous
    [[ "$level" == "unknown" ]] && return 0

    state_file="$MONITOR_STATE_DIR/$key"
    previous="$(cat "$state_file" 2>/dev/null || echo ok)"
    [[ "$level" == "$previous" ]] && return 0

    if ! notify "$level" "$message"; then
        echo "$(date -Is) ERROR no se ha podido enviar el aviso de $key ($level)" >&2
        return 0
    fi
    echo "$(date -Is) $key: $previous -> $level: $message"
    # La prueba en seco no guarda nada: así la primera ejecución real avisa de lo que haya.
    [[ "$MONITOR_DRY_RUN" == "1" ]] || echo "$level" > "$state_file"
}

check_disk() {
    local docker_root paths=(/) path line mount pct level seen=" "
    if docker_root="$(timeout "$DOCKER_TIMEOUT" docker info --format '{{.DockerRootDir}}' 2>/dev/null)" && [[ -n "$docker_root" ]]; then
        paths+=("$docker_root")
    fi

    for path in "${paths[@]}"; do
        # -P: una línea por sistema de ficheros aunque el nombre del dispositivo sea largo.
        line="$(df -P "$path" 2>/dev/null | awk 'NR == 2 { sub(/%/, "", $5); print $6, $5 }')" || line=""
        [[ -n "$line" ]] || continue
        mount="${line% *}"
        pct="${line##* }"
        # Si la raíz de Docker está en el mismo sistema de ficheros que /, se comprueba una vez.
        [[ "$seen" == *" $mount "* ]] && continue
        seen+="$mount "

        if ((pct >= DISK_ALARM_PCT)); then level=alarm
        elif ((pct >= DISK_WARN_PCT)); then level=warn
        else level=ok
        fi
        report "disk$(printf '%s' "$mount" | tr -c 'A-Za-z0-9' '_')" "$level" "disco $mount al $pct %"
    done
}

check_memory() {
    local kb mb level
    kb="$(awk '$1 == "MemAvailable:" { print $2 }' "$MEMINFO_FILE" 2>/dev/null)" || kb=""
    if [[ -z "$kb" ]]; then
        report memory unknown ""
        return
    fi
    mb=$((kb / 1024))

    if ((mb < MEM_ALARM_MB)); then level=alarm
    elif ((mb < MEM_WARN_MB)); then level=warn
    else level=ok
    fi
    report memory "$level" "memoria disponible: $mb MB"
}

# Procesos matados por falta de memoria en los contenedores del proyecto. La fuente principal es el
# contador oom_kill del cgroup de cada contenedor (memory.events, cgroup v2): se lee sin root y no
# se pierde por mucho tiempo que pase. Cuando el que muere es el proceso principal, Docker reinicia
# el contenedor con un cgroup nuevo y el contador vuelve a cero; para ese caso queda docker events.
# Pero Docker solo guarda en memoria los últimos 256 eventos de todos los tipos, contados antes del
# filtro, y cada healthcheck genera tres (exec_create, exec_start y exec_die): con los de
# producción son unos 42 por minuto, así que el búfer cubre unos 6 minutos, y menos con otros
# contenedores en el VPS o durante un despliegue. Por eso es solo un respaldo.
#
# Un OOM es un suceso, no un estado: avisa de cada aumento del contador y de los eventos la primera
# vez que se ven, pero nunca manda «resuelto».
check_oom() {
    local containers id name file count previous now events events_ok=1 names state_file previous_state
    local -a new=()
    local -A counts=()

    # Si Docker no responde, ya avisará la comprobación de salud.
    containers="$(timeout "$DOCKER_TIMEOUT" docker ps --no-trunc --filter "name=^$COMPOSE_PROJECT-" \
        --format '{{.ID}} {{.Names}}' 2>/dev/null)" || return 0

    while read -r id name; do
        [[ -n "$id" ]] || continue
        # Con el driver systemd (el de Docker con cgroup v2) o con cgroupfs.
        for file in "$CGROUP_ROOT/system.slice/docker-$id.scope/memory.events" "$CGROUP_ROOT/docker/$id/memory.events"; do
            [[ -r "$file" ]] || continue
            count="$(awk '$1 == "oom_kill" { print $2 }' "$file")"
            count="${count:-0}"
            previous="$(cat "$MONITOR_STATE_DIR/oom_kill/$id" 2>/dev/null || echo 0)"
            # Menor que el guardado: el contenedor se ha reiniciado y su contador ha vuelto a cero.
            if ((count > previous || (count < previous && count > 0))); then
                new+=("$name")
            fi
            counts[$id]="$count"
            break
        done
    done <<< "$containers"

    now="$(date +%s)"
    events="$(timeout "$DOCKER_TIMEOUT" docker events --since "$((now - OOM_WINDOW_SECONDS))" --until "$now" \
        --filter event=oom --format '{{.Actor.Attributes.name}}' 2>/dev/null)" || events_ok=0

    state_file="$MONITOR_STATE_DIR/oom"
    previous_state="$(cat "$state_file" 2>/dev/null || echo ok)"
    if ((${#new[@]} > 0)) || [[ -n "$events" && "$previous_state" != "alarm" ]]; then
        names="$(printf '%s\n' "${new[@]}" "$events" | sed '/^$/d' | sort -u | paste -sd ',' - | sed 's/,/, /g')"
        if ! notify alarm "proceso matado por falta de memoria en $names"; then
            echo "$(date -Is) ERROR no se ha podido enviar el aviso de oom" >&2
            return 0
        fi
        echo "$(date -Is) oom: $names"
    fi

    [[ "$MONITOR_DRY_RUN" == "1" ]] && return 0
    mkdir -p "$MONITOR_STATE_DIR/oom_kill"
    for id in "${!counts[@]}"; do
        echo "${counts[$id]}" > "$MONITOR_STATE_DIR/oom_kill/$id"
    done
    # Los contadores de los contenedores que ya no existen (recreados en un despliegue) sobran.
    for file in "$MONITOR_STATE_DIR/oom_kill"/*; do
        [[ -e "$file" && -z "${counts[$(basename "$file")]+x}" ]] && rm -f "$file"
    done
    if ((events_ok)); then
        if [[ -n "$events" ]]; then echo alarm > "$state_file"; else echo ok > "$state_file"; fi
    fi
}

check_health() {
    local service container status rc
    for service in nginx postgres redis; do
        container="$COMPOSE_PROJECT-$service-1"
        rc=0
        status="$(timeout "$DOCKER_TIMEOUT" docker inspect --format \
            '{{.State.Status}} {{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' \
            "$container" 2>/dev/null)" || rc=$?
        if ((rc == 124)); then
            report "health_$service" alarm "Docker no responde"
            continue
        elif ((rc != 0)); then
            report "health_$service" alarm "$container no existe"
            continue
        fi

        case "$status" in
            "running healthy") report "health_$service" ok "$container vuelve a estar sano" ;;
            # Recién recreado (por ejemplo, en un despliegue): aún no se sabe.
            "running starting" | "created "*) report "health_$service" unknown "" ;;
            *) report "health_$service" alarm "$container: $status" ;;
        esac
    done
}

# Antigüedad del job listo más viejo de cada cola (ni reservado ni retrasado). El worker atiende
# siempre antes default, así que ahí unos minutos de espera ya indican que está parado o atascado.
# En catalog son normales horas de cola tras las importaciones nocturnas.
check_jobs() {
    local output queue age max_min level
    # Las variables van entre comillas simples porque son las del contenedor de postgres.
    # shellcheck disable=SC2016
    if ! output="$(timeout "$DOCKER_TIMEOUT" docker exec -i "$COMPOSE_PROJECT-postgres-1" \
        sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -XqtA -F " " -v ON_ERROR_STOP=1' 2>/dev/null <<'SQL'
SELECT queue, EXTRACT(EPOCH FROM now())::bigint - MIN(available_at)
FROM jobs
WHERE reserved_at IS NULL AND available_at <= EXTRACT(EPOCH FROM now())
GROUP BY queue;
SQL
    )"; then
        report jobs_default unknown ""
        report jobs_catalog unknown ""
        return
    fi

    for queue in default catalog; do
        age="$(awk -v q="$queue" '$1 == q { print $2 }' <<< "$output")"
        age="${age:-0}"
        if [[ "$queue" == "default" ]]; then max_min="$JOB_MAX_AGE_DEFAULT_MIN"; else max_min="$JOB_MAX_AGE_CATALOG_MIN"; fi

        if ((age > max_min * 60)); then level=alarm; else level=ok; fi
        report "jobs_$queue" "$level" "cola $queue: el job más viejo lleva $((age / 60)) min esperando"
    done
}

check_disk
check_memory
check_oom
check_health
check_jobs

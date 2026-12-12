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
# Un minuto más que el intervalo del cron para no perder eventos entre dos ejecuciones; un evento
# visto dos veces no avisa dos veces porque el estado no cambia.
OOM_WINDOW_SECONDS="${OOM_WINDOW_SECONDS:-360}"
JOB_MAX_AGE_DEFAULT_MIN="${JOB_MAX_AGE_DEFAULT_MIN:-15}"
JOB_MAX_AGE_CATALOG_MIN="${JOB_MAX_AGE_CATALOG_MIN:-720}"
MEMINFO_FILE="${MEMINFO_FILE:-/proc/meminfo}"

if [[ -z "$NTFY_TOPIC" && "$MONITOR_DRY_RUN" != "1" ]]; then
    echo "$(date -Is) ERROR falta NTFY_TOPIC en $MONITOR_ENV_FILE (plantilla: deploy/monitor.env.example)" >&2
    exit 1
fi

mkdir -p "$MONITOR_STATE_DIR"
chmod 700 "$MONITOR_STATE_DIR"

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

    # Un OOM es un suceso, no un estado: que deje de verse en la ventana no significa nada nuevo.
    if [[ "$level" != "ok" || "$key" != "oom" ]]; then
        if ! notify "$level" "$message"; then
            echo "$(date -Is) ERROR no se ha podido enviar el aviso de $key ($level)" >&2
            return 0
        fi
        echo "$(date -Is) $key: $previous -> $level: $message"
    fi
    # La prueba en seco no guarda nada: así la primera ejecución real avisa de lo que haya.
    [[ "$MONITOR_DRY_RUN" == "1" ]] || echo "$level" > "$state_file"
}

check_disk() {
    local docker_root paths=(/) path line mount pct level seen=" "
    if docker_root="$(docker info --format '{{.DockerRootDir}}' 2>/dev/null)" && [[ -n "$docker_root" ]]; then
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

# Docker solo guarda los últimos 256 eventos, así que se miran los de la ventana del cron.
check_oom() {
    local now names
    now="$(date +%s)"
    if ! names="$(docker events --since "$((now - OOM_WINDOW_SECONDS))" --until "$now" \
        --filter event=oom --format '{{.Actor.Attributes.name}}' 2>/dev/null)"; then
        report oom unknown ""
        return
    fi
    names="$(sort -u <<< "$names" | sed '/^$/d' | paste -sd ',' - | sed 's/,/, /g')"

    if [[ -n "$names" ]]; then
        report oom alarm "contenedor matado por falta de memoria: $names"
    else
        report oom ok ""
    fi
}

check_health() {
    local service container status
    for service in nginx postgres redis; do
        container="$COMPOSE_PROJECT-$service-1"
        if ! status="$(docker inspect --format \
            '{{.State.Status}} {{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' \
            "$container" 2>/dev/null)"; then
            report "health_$service" alarm "$container no existe"
            continue
        fi

        case "$status" in
            "running healthy") report "health_$service" ok "$container vuelve a estar sano" ;;
            # Recién recreado (por ejemplo, en un despliegue): aún no se sabe.
            "running starting") report "health_$service" unknown "" ;;
            *) report "health_$service" alarm "$container: $status" ;;
        esac
    done
}

# Antigüedad del job listo más viejo de cada cola (ni reservado ni retrasado). El worker atiende
# siempre antes default, así que ahí unos minutos de espera ya indican que está parado o atascado.
# En catalog son normales horas de cola tras las importaciones nocturnas.
check_jobs() {
    local output queue age max_min level
    if ! output="$(docker exec -i "$COMPOSE_PROJECT-postgres-1" \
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

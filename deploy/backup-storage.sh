#!/usr/bin/env bash
# Copia de seguridad de lo que suben las personas al volumen de imágenes de Kudos (kudos_storage-public):
#   - avatars/, proposals/ y categories/, enteras: todo lo que contienen lo sube un usuario o el administrador;
#   - las carpetas de las imágenes de las fichas que no vienen del catálogo (sin fila en item_sources):
#     propuestas aprobadas y fichas creadas a mano.
#
# Las imágenes del catálogo no se copian: son la mayor parte del volumen (varios GB, gzip apenas las reduce)
# y se vuelven a descargar de los proveedores con `catalog:refresh --older-than=0 --category=<slug>`
# (docs/infra/operacion.md §3). Con STORAGE_SCOPE=all se copia el volumen entero, para una copia puntual.
#
# Pensado para cron del usuario que despliega (no root), por ejemplo a diario a las 03:45, después
# del volcado de la base de datos (backup-db.sh, 03:30):
#   45 3 * * * $HOME/apps/kudos/deploy/backup-storage.sh >> $HOME/backups/kudos/backup.log 2>&1
#
# Variables opcionales: BACKUP_DIR (por defecto ~/backups/kudos), RETENTION_DAYS (por defecto 7),
# STORAGE_VOLUME (por defecto kudos_storage-public), BACKUP_IMAGE (por defecto kudos-api:latest) y
# STORAGE_SCOPE (uploads, por defecto, o all).
set -euo pipefail

REPO_DIR="$(cd "$(dirname "$0")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups/kudos}"
RETENTION_DAYS="${RETENTION_DAYS:-7}"
STORAGE_VOLUME="${STORAGE_VOLUME:-kudos_storage-public}"
BACKUP_IMAGE="${BACKUP_IMAGE:-kudos-api:latest}"
STORAGE_SCOPE="${STORAGE_SCOPE:-uploads}"

# Carpetas del volumen que se copian enteras.
UPLOAD_DIRS=(avatars proposals categories)

if [[ "$STORAGE_SCOPE" != "uploads" && "$STORAGE_SCOPE" != "all" ]]; then
    echo "$(date -Is) ERROR STORAGE_SCOPE debe ser uploads o all, no «$STORAGE_SCOPE»" >&2
    exit 1
fi

# Sin esta comprobación, "docker run -v" crearía un volumen vacío con ese nombre y la copia
# terminaría "bien" pero sin ninguna imagen.
if ! docker volume inspect "$STORAGE_VOLUME" > /dev/null 2>&1; then
    echo "$(date -Is) ERROR no existe el volumen $STORAGE_VOLUME" >&2
    exit 1
fi

# Carpetas de las imágenes de las fichas sin fuente de catálogo. Se leen de la columna images y no del id de
# la ficha, porque las de una propuesta aprobada van a items/{categoría}/{id de la propuesta}/.
list_item_dirs() {
    (
        cd "$REPO_DIR/Backend"
        docker compose -f compose.prod.yml --env-file .env.production exec -T postgres \
            sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -At -v ON_ERROR_STOP=1' <<'SQL'
SELECT DISTINCT regexp_replace(v.value, '/[^/]+$', '')
FROM items i
CROSS JOIN LATERAL jsonb_array_elements(CASE WHEN jsonb_typeof(i.images) = 'array' THEN i.images ELSE '[]'::jsonb END) img
CROSS JOIN LATERAL jsonb_each_text(CASE WHEN jsonb_typeof(img->'variants') = 'object' THEN img->'variants' ELSE '{}'::jsonb END) v
WHERE NOT EXISTS (SELECT 1 FROM item_sources s WHERE s.item_id = i.id)
  AND coalesce(img->>'disk', 'public') = 'public';
SQL
    )
}

if [[ "$STORAGE_SCOPE" == "all" ]]; then
    paths="."
else
    # Si la consulta falla (PostgreSQL parado), set -e corta aquí: mejor sin copia que una copia incompleta que parezca buena.
    item_dirs="$(list_item_dirs)"
    # Solo rutas items/{categoría}/{id}: nada que venga de la base de datos llega a tar sin filtrar.
    paths="$(printf '%s\n' "${UPLOAD_DIRS[@]}"; printf '%s\n' "$item_dirs" | grep -E '^items/[A-Za-z0-9_-]+/[A-Za-z0-9_-]+$' || true)"
fi

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

file="$BACKUP_DIR/kudos-storage-$(date +%Y%m%d-%H%M%S).tar.gz"
# Si algo falla a mitad, no dejar una copia incompleta que parezca válida.
trap 'rm -f "$file.tmp"' EXIT

# tar se ejecuta en un contenedor efímero de la imagen de la API, que ya está en el VPS y tiene el
# mismo usuario www-data que escribe las imágenes:
#   - el volumen se monta en solo lectura y sin red;
#   - --pull never: la imagen se construye en local; nunca se descarga una "kudos-api" de un registro;
#   - --entrypoint sh salta el entrypoint de Laravel (cachea la configuración y necesita el .env);
#   - la lista de rutas entra por stdin y solo se pasan a tar las que existen (una carpeta como proposals/
#     no existe hasta la primera propuesta); con la lista vacía, tar deja un archivo vacío válido;
#   - la salida va por stdout, así que el fichero es del usuario del cron y no de root.
printf '%s\n' "$paths" | docker run -i --rm --pull never --network none \
    -v "$STORAGE_VOLUME":/data:ro \
    --entrypoint sh \
    "$BACKUP_IMAGE" -c 'cd /data && while IFS= read -r p; do if [ -n "$p" ] && [ -e "$p" ]; then printf "%s\n" "$p"; fi; done > /tmp/paths && tar -czf - -T /tmp/paths' \
    > "$file.tmp"

# Comprueba que el gzip está entero antes de darlo por bueno.
gzip -t "$file.tmp"
count="$(tar -tzf "$file.tmp" | grep -vc '/$' || true)"

mv "$file.tmp" "$file"
chmod 600 "$file"

# Rotación: borra las copias de imágenes con más de RETENTION_DAYS días (los .dump los rota backup-db.sh).
find "$BACKUP_DIR" -name 'kudos-storage-*.tar.gz' -mtime +"$RETENTION_DAYS" -delete

echo "$(date -Is) OK $file ($(du -h "$file" | cut -f1), $count ficheros, alcance $STORAGE_SCOPE)"

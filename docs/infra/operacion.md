# Operación

## 1. Operación diaria

| Tarea | Orden |
|---|---|
| Desplegar una versión (la imagen la publica el CI) | Desde tu equipo: `gh release create vX.Y.Z --target main --generate-notes` (el workflow de despliegue pide aprobación, copia la base de datos, despliega y publica el frontend; §2) |
| Desplegar a mano (sin el workflow) | `cd ~/apps/kudos && ./deploy.sh <sha-corto>` (o `main`) |
| Volver a la versión anterior | Desde tu equipo: `gh workflow run deploy.yml -f ref=<anterior>`. A mano: `cd ~/apps/kudos && ./deploy.sh <anterior>` (la etiqueta `previous=` de `.deployed-tag`) |
| Ver qué versión está desplegada | `cat ~/apps/kudos/.deployed-tag` |
| Construir las imágenes en el servidor (primer despliegue) | `cd ~/apps/kudos && SKIP_BACKUP=1 ./deploy.sh` (sin etiqueta) |
| Ver logs | `kudos-dc logs -f --tail=100 app worker scheduler nginx` |
| Estado | `kudos-dc ps` |
| Aplicar un cambio en `.env.production` | `kudos-dc up -d` (recrea los contenedores afectados) |
| Comando de artisan | `kudos-dc exec app php artisan <comando>` |
| Log de auditoría de moderación | `kudos-dc exec app sh -c 'tail -n 50 storage/logs/moderation/*.log'` |
| Reintentar jobs fallidos | `kudos-dc exec app php artisan queue:retry all` |
| Ver las tareas programadas | `kudos-dc exec app php artisan schedule:list` |
| Logs del scheduler | `kudos-dc logs -f --tail=100 scheduler` |

**Lo que crece:** `monitor.sh` avisa del disco, la memoria y la cola. Para ver el margen de Redis (los umbrales, en
[produccion.md](produccion.md) §1), el pico de memoria de cada contenedor y las tablas más grandes, todo de solo lectura:

```bash
kudos-dc exec -T redis redis-cli INFO | grep -E 'used_memory_human|used_memory_peak_human|evicted_keys|rdb_last_bgsave_status|rdb_last_cow_size'
for s in app worker scheduler postgres redis nginx; do printf '%s ' "$s"; docker exec "kudos-$s-1" cat /sys/fs/cgroup/memory.peak; done
kudos-dc exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT relname, n_live_tup, pg_size_pretty(pg_total_relation_size(relid)) FROM pg_stat_user_tables ORDER BY pg_total_relation_size(relid) DESC LIMIT 12"'
```

Nunca edites ficheros del repositorio en el servidor: el cambio se hace en local, se sube a
`main`, el CI publica sus imágenes en GHCR y se despliega con una release (o a mano con `./deploy.sh <sha-corto>`, que usa
`git pull --ff-only` y falla si encuentra cambios locales). Si los paquetes de GHCR son privados,
antes hace falta `docker login ghcr.io` (ver §2).

`POSTGRES_PASSWORD` solo se aplica la primera vez que se crea el volumen. Si cambias
`DB_PASSWORD` más adelante, hay que cambiarla también dentro de PostgreSQL (`ALTER USER`).

## 2. Desplegar una versión

Desplegar es decisión del humano: no hay despliegue en cada fusión a `main`, y los agentes no lanzan el *workflow* ni crean *releases* (R10).

**Flujo** (`.github/workflows/deploy.yml`, workflow `Despliegue`):

1. Se dispara al publicar una *release* `v*` o con `workflow_dispatch` (entrada `ref`: etiqueta de git o SHA).
2. El job `check` resuelve la referencia a un commit, comprueba que está en `main`, que el workflow `Tests` terminó en verde para ese commit con un push a `main` y que existen en GHCR las dos imágenes con su SHA corto (solo se publican las de los commits que llegan a `main` con un push, «Imágenes en GHCR»).
3. El job `deploy` espera la aprobación del entorno `production`. Después se conecta por SSH y envía solo el SHA corto, que `deploy/deploy-entry.sh` valida y pasa a `deploy.sh` (copia, migración, `/up` y vuelta atrás, más abajo).
4. Con la API sana (`https://api.kudos.dcerdan.es/up`), lanza el *deploy hook* de Vercel para publicar el frontend, así que nunca usa campos de la API que aún no existen. El *hook* construye la punta de `main`: si el commit desplegado no lo es, no se publica el frontend y el *workflow* avisa.

**Desplegar:**

```bash
gh release create vX.Y.Z --target main --generate-notes
```

**Volver atrás:**

```bash
gh workflow run deploy.yml -f ref=<etiqueta o SHA anterior>
```

Despliega esa versión del backend (con copia previa y comprobación de `/up`, como cualquier otro). El frontend se vuelve atrás aparte, con *Instant Rollback* en Vercel (Deployments → el despliegue anterior → ⋯).

**Si una migración rompe.** Volver a la imagen anterior no deshace las migraciones. Si el esquema queda a medias o la versión anterior falla con el esquema nuevo, restaura la copia que `deploy.sh` hizo justo antes de migrar (la última de `~/backups/kudos`; orden en §3). Por eso las migraciones han de ser compatibles hacia atrás (*expand/contract*, `docs/guia-agentes.md` R5).

**Configuración** (la hace el humano):

- En `~/.ssh/authorized_keys` del VPS, la clave de despliegue solo puede lanzar el script de entrada: `command="/home/<usuario>/apps/kudos/deploy/deploy-entry.sh",restrict ssh-ed25519 AAAA… kudos-deploy`.
- En GitHub, el entorno `production` con aprobación obligatoria y limitado a la rama `main` y a las etiquetas `v*`, y en él los *secrets* `DEPLOY_SSH_KEY` (clave privada), `DEPLOY_HOST` (`usuario@servidor`), `DEPLOY_KNOWN_HOSTS` (la línea del servidor para `known_hosts`) y `VERCEL_DEPLOY_HOOK_URL`.
- En Vercel, un *deploy hook* para la rama `main`, cuya URL va en el *secret* anterior.

**Cambios en `Frontend/vercel.json`.** `git.deploymentEnabled.main: false` impide que cada push a `main` publique producción (solo afecta a los despliegues por commit; las vistas previas de los PR siguen igual). El *deploy hook* sí construye, pero el `ignoreCommand` (`scripts/vercel-ignore-build.sh`) se ejecuta también en sus builds y lo cancelaría cuando `main` no cambia `Frontend/`: por eso en producción construye siempre, y en las vistas previas solo si la rama cambia `Frontend/` respecto a `main` ([frontend/arquitectura.md](../frontend/arquitectura.md), *Vistas previas*). El frontend de producción solo se publica con el *deploy hook*, al final de un despliegue.

### Imágenes en GHCR

El VPS ya no compila: descarga las imágenes que el CI construyó y probó.

- **Publicación.** `.github/workflows/images.yml` se lanza cuando el workflow `Tests` termina en verde tras un push a `main` (espera a todos sus jobs, incluido el de scripts). Construye para `linux/amd64` y publica `ghcr.io/d4vc3r/kudos-api` (etapa `app`, la usan app, worker y scheduler) y `ghcr.io/d4vc3r/kudos-web` (etapa `web`, el nginx interno), cada una con el SHA corto (7 caracteres) del commit y con `main`. Las *actions* van por SHA y el `GITHUB_TOKEN` solo lleva `contents: read` y `packages: write`.
- **Etiquetas disponibles**, con `gh` (el paquete se llama `kudos-api` o `kudos-web`; en una cuenta de organización, `/orgs/<org>/…`):

  ```bash
  gh api /users/D4VC3R/packages/container/kudos-api/versions --jq '.[] | {created_at, tags: .metadata.container.tags}'
  ```

- **Despliegue** (`deploy.sh`, desde `~/apps/kudos`; lo ejecuta el humano o el *workflow* de despliegue; R10):
  - `./deploy.sh <etiqueta>`: `git pull`, copia de la base de datos (`deploy/backup-db.sh`; si falla, no se sigue), `docker compose pull app nginx` con esa etiqueta, migraciones, arranque y comprobación de `/up`. Acepta el SHA corto, el SHA completo (lo acorta a 7) o `main`.
  - `./deploy.sh` sin etiqueta: construye las imágenes en el servidor (primer despliegue del VPS), y las etiqueta `main`. En ese primer despliegue aún no hay base de datos que copiar: `SKIP_BACKUP=1 ./deploy.sh`.
  - Tras arrancar, comprueba `http://127.0.0.1:8001/up` con reintentos (24 de 5 s por defecto, porque el *entrypoint* genera las cachés al arrancar). Si no responde, o si `docker compose up -d` falla (con etiqueta), vuelve a la etiqueta que estaba en `.deployed-tag`, avisa de que **las migraciones no se han deshecho** y sale con error. Si no hay una versión anterior distinta, solo avisa y sale con error.
  - Guarda en `~/apps/kudos/.deployed-tag` la etiqueta desplegada (`current=`) y la anterior (`previous=`), solo después de que `/up` responda. Para volver atrás a mano: `./deploy.sh <anterior>`. La función `kudos-dc` (§1) lee ese fichero para usar siempre la versión en marcha.
  - Antes de migrar comprueba que están las dos imágenes; tras migrar con éxito, deja `kudos-api:latest` apuntando a la desplegada (lo usa `backup-storage.sh`, §3): si las migraciones fallan, sigue apuntando a la versión en marcha. Al terminar borra las etiquetas descargadas que no sean la desplegada, la anterior ni `main`.
- **Paquete privado.** Si los paquetes de GHCR son privados, el VPS necesita `docker login ghcr.io` con un token personal de solo lectura (`read:packages`). Si son públicos (como ahora), no hace falta nada.
- **Scripts en el CI.** El job «Scripts (shellcheck y deploy.sh)» de `tests.yml` pasa `shellcheck` a los scripts de despliegue y del frontend y ejecuta sus tests (`deploy/tests/` y `Frontend/scripts/tests/`), con `docker`, `git` y `curl` falsos. Como `images.yml` espera a `Tests`, un fallo ahí también bloquea la publicación.

## 3. Copias de seguridad

Hay dos scripts y los dos dejan las copias en `~/backups/kudos`, con 7 días de rotación:

- `backup-db.sh`: volcado de PostgreSQL (`kudos-AAAAMMDD-HHMMSS.dump`).
- `backup-storage.sh`: `tar.gz` de lo que suben las personas al volumen `kudos_storage-public`
  (`kudos-storage-AAAAMMDD-HHMMSS.tar.gz`):
  - `avatars/`, `proposals/` y `categories/`, enteras;
  - las imágenes de las fichas que no vienen del catálogo (propuestas aprobadas y fichas creadas a
    mano). Las saca de la columna `images` de las fichas sin fila en `item_sources`, así que
    necesita PostgreSQL en marcha.

  Usa la imagen `kudos-api:latest` que deja `deploy.sh` y monta el volumen en solo lectura.

  Las imágenes del catálogo **no se copian**. Son casi todo el volumen: 2,3 GB el 11-12-2026,
  unos 6 GB previstos al llegar a las ~26.000 fichas, y gzip apenas las reduce. Siete copias
  diarias llenarían el disco. Si se pierden, se vuelven a descargar de los proveedores (ver
  «Recuperar las imágenes del catálogo», más abajo). Para una copia puntual del volumen entero,
  por ejemplo antes de una operación arriesgada:
  `STORAGE_SCOPE=all ~/apps/kudos/deploy/backup-storage.sh`. Antes, comprueba que hay sitio
  (`df -h /`).

```bash
mkdir -p ~/backups/kudos
~/apps/kudos/deploy/backup-db.sh          # prueba manual: debe imprimir "OK ... .dump"
~/apps/kudos/deploy/backup-storage.sh     # prueba manual: debe imprimir "OK ... .tar.gz"
crontab -e
```

Añade estas líneas (cada día a las 03:30 y a las 03:45; se conservan 7 días):

```
30 3 * * * $HOME/apps/kudos/deploy/backup-db.sh >> $HOME/backups/kudos/backup.log 2>&1
45 3 * * * $HOME/apps/kudos/deploy/backup-storage.sh >> $HOME/backups/kudos/backup.log 2>&1
```

Espacio: cada volcado ocupa unos 4 MB, y cada copia de las subidas lo que hayan subido las
personas (12 KB el 11-12-2026). Cada línea del log ocupa menos de 200 bytes.

Las copias se quedan en el disco del VPS: protegen de un error (una migración, un borrado), pero
no de perder el servidor. Para eso hay que llevarlas fuera, por ejemplo desde tu equipo con
`rsync -a vps:backups/kudos/ <carpeta local>/`.

Restaurar un volcado (borra y recrea las tablas que contiene):

```bash
kudos-dc exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' < ~/backups/kudos/kudos-AAAAMMDD-HHMMSS.dump
```

Restaurar las imágenes. Sobrescribe y añade ficheros, pero no borra los que no estén en la copia,
y el volumen tiene que existir ya (lo crea `deploy.sh`). tar corre como `www-data`, así que los
ficheros quedan con el dueño correcto:

```bash
docker run --rm -i --pull never --network none -v kudos_storage-public:/data --entrypoint tar kudos-api:latest -xzf - -C /data < ~/backups/kudos/kudos-storage-AAAAMMDD-HHMMSS.tar.gz
```

Recuperar las imágenes del catálogo: se reimporta cada categoría, que vuelve a descargar sus
imágenes. Solo encola; el worker trabaja en la cola `catalog` respetando los límites de cada
proveedor, así que tarda horas:

```bash
for c in peliculas series videojuegos destinos; do kudos-dc exec app php artisan catalog:refresh --older-than=0 --category=$c --batch=100000; done
```

`deploy/backup-storage.sh` hace un `tar.gz` en `~/backups/kudos`, con la misma rotación que los volcados (`RETENTION_DAYS`, 7 días). Desde el 11-12-2026 copia solo lo que suben las personas: `avatars/`, `proposals/`, `categories/` y las imágenes de las fichas sin fuente de catálogo. Las del catálogo ocupaban ya 2,3 GB y se pueden volver a descargar (§3). Con `STORAGE_SCOPE=all` copia el volumen entero. El `tar` corre en un contenedor efímero de `kudos-api:latest` (`--pull never`, `--network none`, volumen `:ro`). Antes de copiar comprueba que el volumen existe, y después que el gzip está entero. La instalación, la línea de cron (03:45, después de `backup-db.sh`) y la restauración están en §3; en el VPS lo instala el humano.

## 4. Vigilancia

Hay dos piezas, y ninguna gasta memoria fija en el VPS:

- **Desde fuera:** el workflow `Vigilancia` (`.github/workflows/uptime.yml`) hace `curl` a
  `https://api.kudos.dcerdan.es/api/health` y a `https://kudos.dcerdan.es/` en los minutos 7, 22, 37
  y 52 de cada hora. `/api/health` responde 200 solo si la base de datos y Redis contestan y el job
  listo más viejo de la cola no pasa del margen de `monitor.sh` (15 minutos en `default`, 12 horas
  en `catalog`); si no, 503 sin más detalle, y el motivo queda en el log de la API (`kudos-dc logs
  app | grep 'Comprobación de salud'`). `/up` no cambia: solo dice que Laravel arranca y es lo que
  miran `deploy.sh` y el *healthcheck* de nginx, para que una cola atrasada no haga fallar un
  despliegue. Una API anterior a `/api/health` responde 404: entonces el workflow comprueba `/up` y
  deja un aviso en el resumen, sin ponerse en rojo. Si alguna de las dos falla tras dos reintentos,
  el workflow acaba en rojo y GitHub avisa por correo a quien modificó por última vez su línea
  `cron` (comprueba en *Settings → Notifications → Actions* de tu cuenta de GitHub que tienes
  activados los avisos de los workflows fallidos). No hay que instalar nada. Limitaciones de GitHub:
  las ejecuciones programadas pueden retrasarse en horas de carga y, en un repositorio público, el
  `schedule` se desactiva tras 60 días sin actividad; se reactiva en *Actions → Vigilancia → Enable
  workflow*. Para lanzarlo a mano: *Run workflow*.
- **Desde dentro:** `deploy/monitor.sh`, con cron cada 5 minutos. Comprueba:
  - el uso de `/` y de la raíz de Docker (aviso al 80 %, alarma al 90 %);
  - `MemAvailable` de `/proc/meminfo` (aviso por debajo de 512 MB, alarma por debajo de 256 MB);
  - los procesos matados por falta de memoria. La fuente principal es el contador `oom_kill` de
    `memory.events` en el cgroup de cada contenedor `kudos-*`
    (`/sys/fs/cgroup/system.slice/docker-<id>.scope/`, con cgroup v2 y el driver systemd; se lee sin
    root): avisa cada vez que sube. Si el que muere es el proceso principal, Docker reinicia el
    contenedor con un cgroup nuevo y el contador vuelve a cero, así que el script también mira
    `docker events --filter event=oom` de los últimos 6 minutos. Ese respaldo tiene un límite:
    Docker solo guarda en memoria los últimos 256 eventos de **todos** los tipos (se cuentan antes
    del filtro), y cada *healthcheck* genera tres (`exec_create`, `exec_start` y `exec_die`). Con
    los de producción (postgres y redis cada 10 s, nginx cada 30 s) son unos 42 eventos por minuto:
    el búfer cubre unos 6 minutos, y menos si hay otros contenedores en el VPS o durante un
    despliegue. En ese caso, un OOM del proceso principal puede perderse sin aviso;
  - la salud de `kudos-nginx-1`, `kudos-postgres-1` y `kudos-redis-1` (uno recién creado, en
    `created` o `starting`, no cuenta);
  - la antigüedad del job listo más viejo de cada cola: más de 15 minutos en `default` indica que el
    worker está parado o atascado; en `catalog` el margen es de 12 horas, porque tras las
    importaciones nocturnas es normal que haya horas de cola.

  Avisa por [ntfy](https://ntfy.sh) **solo cuando cambia el estado** de una comprobación: una vez
  al aparecer el problema, otra si empeora (de aviso a alarma) y otra al resolverse (salvo los OOM,
  que son sucesos sueltos). Si ntfy no responde, lo reintenta en la siguiente ejecución. Lo que no
  se puede comprobar (por ejemplo, la cola con PostgreSQL caído) no cambia el estado.

Instalación de `monitor.sh` (una vez):

1. Instala la aplicación de ntfy en el móvil.
2. Crea la configuración, fuera del repositorio. El *topic* es una cadena aleatoria que hace de
   contraseña: quien la conozca puede leer los avisos y publicar en ella.

   ```bash
   mkdir -p ~/.config/kudos
   install -m 600 ~/apps/kudos/deploy/monitor.env.example ~/.config/kudos/monitor.env
   sed -i "s/^NTFY_TOPIC=$/NTFY_TOPIC=kudos-$(openssl rand -hex 16)/" ~/.config/kudos/monitor.env
   grep '^NTFY_TOPIC=' ~/.config/kudos/monitor.env    # suscríbete a este topic en la aplicación
   ```

   Los umbrales se pueden cambiar en el mismo fichero; vacíos usan los valores de arriba.
3. Prueba en seco, que imprime lo que avisaría sin enviar nada ni guardar el estado (con todo sano
   no imprime nada):

   ```bash
   MONITOR_DRY_RUN=1 ~/apps/kudos/deploy/monitor.sh
   ```

4. Prueba que llega una notificación al móvil:

   ```bash
   . ~/.config/kudos/monitor.env && curl -fsS -H "Title: Kudos: prueba" -d "Prueba de la vigilancia" "${NTFY_SERVER:-https://ntfy.sh}/$NTFY_TOPIC"
   ```

5. Comprueba lo que alcanzan el cgroup y el búfer de eventos de este VPS. La primera orden debe
   imprimir `cgroup2fs` y la segunda, `oom_kill 0` (o el número de OOM desde que arrancó el
   worker); si falla, solo queda `docker events`. La tercera imprime la fecha del evento más
   antiguo que Docker recuerda de los últimos 15 minutos: si es posterior a hace 6 minutos, el
   búfer no cubre el intervalo del cron.

   ```bash
   stat -fc %T /sys/fs/cgroup
   grep oom_kill "/sys/fs/cgroup/system.slice/docker-$(docker inspect -f '{{.Id}}' kudos-worker-1).scope/memory.events"
   date -d @"$(docker events --since 15m --until "$(date +%s)" --format '{{.Time}}' | head -1)"
   ```

   `--until` no admite `now`: hace falta una fecha, y `$(date +%s)` es la actual. Sin `--until`,
   la orden se queda esperando eventos nuevos.
6. `crontab -e` y añade esta línea:

   ```
   */5 * * * * $HOME/apps/kudos/deploy/monitor.sh >> $HOME/backups/kudos/monitor.log 2>&1
   ```

El log solo crece cuando cambia un estado (una línea por cambio). El estado se guarda en
`~/.local/state/kudos-monitor/`, un fichero por comprobación y otro por contenedor en `oom_kill/`:
si lo borras, la siguiente ejecución vuelve a avisar de todo lo que siga mal. Un bloqueo (`flock`)
impide que dos ejecuciones se solapen, y cada llamada a Docker se corta a los 30 s.

---

## 5. Tareas programadas y colas

El servicio `scheduler` ejecuta `php artisan schedule:work` (128M) y lanza las tareas de
`Backend/routes/console.php`, que encolan jobs en la cola `catalog` o `default`, salvo las purgas
(`*:prune` y `queue:prune-failed`), que son sentencias directas. El `worker` (512M, con
`memory_limit` de 384M) escucha `--queue=default,catalog` y atiende siempre antes `default` (avisos de
estreno de la wishlist). Los avatares y las imágenes de las propuestas no pasan por la cola: se procesan en `app`.

Tareas actuales, en UTC:

- `affinities:recalculate`: cada día a las 02:00.
- `conversations:prune`: cada día a las 02:30.
- `reported-messages:prune`: cada día a las 02:35.
- `notifications:prune`: cada día a las 02:40.
- `imports:prune`: cada día a las 02:45.
- `queue:prune-failed --hours=720`: cada día a las 02:50.
- `connection-breaks:prune`: cada día a las 02:55.
- `items:recalculate-stats`: cada día a las 03:00.
- `items:recalculate-quality`: los lunes a las 03:30.
- `catalog:fetch-new --all`: cada día a las 04:00.
- `catalog:refresh`: cada día a las 05:00.
- `catalog:purge-stale`: los domingos a las 05:30.
- `wishlist:notify-releases`: cada día a las 06:00.

Cómo comprobarlo:

```bash
kudos-dc ps                                         # scheduler y worker "Up"
kudos-dc exec app php artisan schedule:list         # las diez tareas con su próxima ejecución
kudos-dc logs scheduler                             # una línea por tarea lanzada
kudos-dc logs -f worker                             # los jobs de catalog procesándose
```

Recálculo manual. Si `bayes_score` o `quality_score` quedan a 0 (por ejemplo, tras cargar ítems
sin pasar por el importador), las colas de votación y los destacados quedan vacíos hasta el primer recálculo:

```bash
kudos-dc exec app php artisan items:recalculate-stats
kudos-dc exec app php artisan items:recalculate-quality
```

Los dos comandos solo encolan; el worker hace el trabajo.

Ojo con las horas: el `crontab` del host lanza `backup-db.sh` a las 03:30 y `backup-storage.sh` a las 03:45,
en la hora del host, mientras que las tareas de Laravel van en UTC.

## 6. Reparación de destinos

`catalog:repair-places` limpia los destinos ya cargados. Lo ejecuta el humano (R10: los agentes no lo ejecutan contra producción), y solo hace falta cuando cambian las reglas del alcance de los destinos:

- retira (pasan a `inactive`, como `catalog:purge-stale`) los destinos que no son destinos (condados, provincias, áreas metropolitanas y municipios de México) y los duplicados (una ciudad y su municipio, con el mismo nombre, el mismo país y a menos de 25 km);
- encola un `ImportCatalogItemJob` por cada destino activo que no tiene foto o, si es una ciudad, no tiene `region`: al reimportar recupera la foto y la región. Lo retirado no se reimporta y sigue inactivo.

Una consulta a WDQS por cada 100 ciudades. Si Wikidata falla, no cambia nada y sale con error: vuelve a lanzarlo más tarde.

```bash
dc exec app php artisan catalog:repair-places --dry-run   # lista lo que haría sin cambiar nada
dc exec app php artisan catalog:repair-places
```

Antes de ejecutarlo de verdad, revisa la tabla de retiradas del `--dry-run`. Casos de control: **no** deben salir Filadelfia (Q1345), Esmirna (Q35997) ni Halifax (Q2141), que el alcance conserva a propósito, y **sí** los distritos de Nueva York, los condados y Waukesha (Q370654).

Después, el worker va reimportando (cola `catalog`). Para contar los destinos activos que siguen sin foto: `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT count(*) FROM items i JOIN categories c ON c.id = i.category_id WHERE c.slug = '"'"'destinos'"'"' AND i.status = '"'"'active'"'"' AND jsonb_array_length(i.images) = 0;"'`.

# Operación

El día a día de la API en el VPS, una vez hecha la [puesta en marcha](puesta-en-marcha.md). Lo ejecuta el humano; los agentes no tocan producción, ni lanzan el *workflow* de despliegue, ni crean *releases* (R10).

## 1. Órdenes de cada día

Todas usan esta función, que va en el `~/.bashrc` del servidor. Lee de `.deployed-tag` la etiqueta de las imágenes en marcha: sin ella, `up -d` usaría `main` y podría cambiar la versión desplegada (antes del primer despliegue el fichero no existe y se usa `main`).

```bash
kudos-dc() {
    KUDOS_TAG="$(sed -n 's/^current=//p' ~/apps/kudos/.deployed-tag 2>/dev/null)" \
        docker compose -f ~/apps/kudos/Backend/compose.prod.yml --env-file ~/apps/kudos/Backend/.env.production "$@"
}
```

| Tarea | Orden |
|---|---|
| Estado | `kudos-dc ps` |
| Logs | `kudos-dc logs -f --tail=100 app worker scheduler nginx` |
| Log de auditoría de moderación | `kudos-dc exec app sh -c 'tail -n 50 storage/logs/moderation/*.log'` |
| Comando de artisan | `kudos-dc exec app php artisan <comando>` |
| Aplicar un cambio en `.env.production` | `kudos-dc up -d` (recrea los contenedores afectados) |
| Versión desplegada y la anterior | `cat ~/apps/kudos/.deployed-tag` |

- **Nunca edites ficheros del repositorio en el servidor:** `deploy.sh` usa `git pull --ff-only` y falla si encuentra cambios locales. El cambio se hace en local, llega a `main` y se despliega (§2).
- **Contraseña de la base de datos:** `POSTGRES_PASSWORD` solo se aplica al crear el volumen. Si cambias `DB_PASSWORD` más adelante, hay que cambiarla también dentro de PostgreSQL (`ALTER USER`).

**Lo que crece:** `monitor.sh` avisa del disco, la memoria y la cola. Para ver el margen de Redis (los umbrales, en
[produccion.md](produccion.md) §1), el pico de memoria de cada contenedor y las tablas más grandes, todo de solo lectura:

```bash
kudos-dc exec -T redis redis-cli INFO | grep -E 'used_memory_human|used_memory_peak_human|evicted_keys|rdb_last_bgsave_status|rdb_last_cow_size'
for s in app worker scheduler postgres redis nginx; do printf '%s ' "$s"; docker exec "kudos-$s-1" cat /sys/fs/cgroup/memory.peak; done
kudos-dc exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT relname, n_live_tup, pg_size_pretty(pg_total_relation_size(relid)) FROM pg_stat_user_tables ORDER BY pg_total_relation_size(relid) DESC LIMIT 12"'
```

## 2. Desplegar una versión

Desplegar es decisión del humano: no hay despliegue en cada fusión a `main`. Desde tu equipo:

```bash
gh release create vX.Y.Z --target main --generate-notes
```

El *workflow* `Despliegue` (`.github/workflows/deploy.yml`) se lanza al publicar una *release* `v*`, o a mano con una etiqueta o un SHA:

1. Comprueba que el commit está en `main`, que `Tests` terminó en verde para él y que sus dos imágenes están en GHCR.
2. Espera la aprobación del entorno `production`, se conecta por SSH y envía solo el SHA corto, que `deploy/deploy-entry.sh` valida y pasa a `deploy.sh`.
3. Con la API sana, lanza el *deploy hook* de Vercel para publicar el frontend, así que nunca usa campos de la API que aún no existen. El *hook* construye la punta de `main`: si el commit desplegado no lo es, no se publica el frontend y el *workflow* avisa.

**`deploy.sh`** hace, en este orden: `git pull`, copia de la base de datos (si falla, no sigue), descarga de las imágenes, migraciones, arranque y comprobación de `/up`. Guarda la versión en `.deployed-tag` solo cuando `/up` responde. Si no arranca, vuelve sola a la anterior y sale con error. A mano, desde `~/apps/kudos`:

- `./deploy.sh <sha-corto>` (o `main`).
- `./deploy.sh`, sin etiqueta: construye las imágenes en el servidor, que es lo que hace el primer despliegue.

**Volver atrás:**

```bash
gh workflow run deploy.yml -f ref=<etiqueta o SHA anterior>
```

O en el servidor, `./deploy.sh <anterior>`, con la etiqueta `previous=` de `.deployed-tag`. El frontend se vuelve atrás aparte, con *Instant Rollback* en Vercel (Deployments → el despliegue anterior → ⋯).

**Si una migración rompe.** Volver a la imagen anterior **no deshace las migraciones**. Si el esquema queda a medias o la versión anterior falla con el esquema nuevo, restaura la copia que `deploy.sh` hizo justo antes de migrar (la última de `~/backups/kudos`; §3). Por eso las migraciones han de ser compatibles hacia atrás (*expand/contract*, [guía](../guia-agentes.md) R5).

**Imágenes.** `.github/workflows/images.yml` las publica en GHCR cuando `Tests` termina en verde tras un push a `main`: `kudos-api` (app, worker y scheduler) y `kudos-web` (el nginx interno), con el SHA corto (7 caracteres) y con `main`. Son públicas; si pasaran a privadas, el VPS necesitaría `docker login ghcr.io` con un token de solo lectura (`read:packages`). Para ver las etiquetas:

```bash
gh api /users/D4VC3R/packages/container/kudos-api/versions --jq '.[] | {created_at, tags: .metadata.container.tags}'
```

**Vercel.** `git.deploymentEnabled.main: false` en `Frontend/vercel.json` impide que cada push a `main` publique producción; solo lo hace el *deploy hook*. El `ignoreCommand` también se ejecuta en sus builds, y por eso en producción construye siempre; en las vistas previas, solo si la rama cambia `Frontend/`.

**Service worker.** `Frontend/public/sw.js` se sirve con `no-cache` (`headers` de `vercel.json`): cada navegador lo comprueba al navegar y cambia a la versión nueva sin cerrar pestañas. No guarda nada, así que un despliegue o una vuelta atrás no dejan páginas antiguas. **Para retirarlo no se borra el archivo**: `/sw.js` pasaría a responder con `app.html` y los navegadores que ya lo tienen lo conservarían. Se quita su registro de `main.jsx` y se publica en su lugar uno que se da de baja:

```js
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.registration.unregister()));
```

Ese archivo se queda publicado: quien no haya vuelto a entrar sigue teniendo el anterior. Retirarlo anula también las suscripciones a los avisos *push*: antes se quitan las claves del servidor (`VAPID_*`), para que Kudos deje de ofrecerlos.

**Configuración** (una vez):

- En `~/.ssh/authorized_keys` del VPS, la clave de despliegue solo puede lanzar el script de entrada: `command="/home/<usuario>/apps/kudos/deploy/deploy-entry.sh",restrict ssh-ed25519 AAAA… kudos-deploy`.
- En GitHub, el entorno `production` con aprobación obligatoria y limitado a la rama `main` y a las etiquetas `v*`, y en él los *secrets* `DEPLOY_SSH_KEY` (clave privada), `DEPLOY_HOST` (`usuario@servidor`), `DEPLOY_KNOWN_HOSTS` (la línea del servidor para `known_hosts`) y `VERCEL_DEPLOY_HOOK_URL`.
- En Vercel, un *deploy hook* para la rama `main`, cuya URL va en el *secret* anterior.

## 3. Copias de seguridad

Dos scripts dejan las copias en `~/backups/kudos`, con 7 días de rotación:

- `backup-db.sh`: volcado de PostgreSQL (`kudos-AAAAMMDD-HHMMSS.dump`, unos 4 MB).
- `backup-storage.sh`: lo que suben las personas al volumen `kudos_storage-public` (`kudos-storage-AAAAMMDD-HHMMSS.tar.gz`). Son los avatares, las propuestas, las categorías y las imágenes de las fichas que no vienen del catálogo, que saca de la base de datos: necesita PostgreSQL en marcha.

Las imágenes del catálogo **no se copian**: son casi todo el volumen (2,3 GB el 11-12-2026, unos 6 GB previstos con ~26.000 fichas), gzip apenas las reduce y siete copias llenarían el disco. Si se pierden, se vuelven a descargar (más abajo). Para una copia puntual del volumen entero, por ejemplo antes de una operación arriesgada, comprueba que hay sitio (`df -h /`) y lanza `STORAGE_SCOPE=all ~/apps/kudos/deploy/backup-storage.sh`.

**Instalación** (una vez):

```bash
mkdir -p ~/backups/kudos
~/apps/kudos/deploy/backup-db.sh          # prueba manual: debe imprimir "OK ... .dump"
~/apps/kudos/deploy/backup-storage.sh     # prueba manual: debe imprimir "OK ... .tar.gz"
crontab -e
```

Añade estas líneas. Las horas son las del host, mientras que las tareas de Laravel van en UTC (§5):

```
30 3 * * * $HOME/apps/kudos/deploy/backup-db.sh >> $HOME/backups/kudos/backup.log 2>&1
45 3 * * * $HOME/apps/kudos/deploy/backup-storage.sh >> $HOME/backups/kudos/backup.log 2>&1
```

**Fuera del VPS.** Las copias se quedan en su disco: protegen de un error (una migración, un borrado), pero
no de perder el servidor. Para eso hay que llevarlas fuera, por ejemplo desde tu equipo con
`rsync -a vps:backups/kudos/ <carpeta local>/`.

**Restaurar un volcado** (borra y recrea las tablas que contiene):

```bash
kudos-dc exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' < ~/backups/kudos/kudos-AAAAMMDD-HHMMSS.dump
```

**Restaurar las imágenes.** Sobrescribe y añade ficheros, pero no borra los que no estén en la copia,
y el volumen tiene que existir ya (lo crea `deploy.sh`). tar corre como `www-data`, así que los
ficheros quedan con el dueño correcto:

```bash
docker run --rm -i --pull never --network none -v kudos_storage-public:/data --entrypoint tar kudos-api:latest -xzf - -C /data < ~/backups/kudos/kudos-storage-AAAAMMDD-HHMMSS.tar.gz
```

**Recuperar las imágenes del catálogo:** se reimporta cada categoría, que vuelve a descargar sus
imágenes. Solo encola; el worker trabaja en la cola `catalog` respetando los límites de cada
proveedor, así que tarda horas:

```bash
for c in peliculas series videojuegos destinos; do kudos-dc exec app php artisan catalog:refresh --older-than=0 --category=$c --batch=100000; done
```

## 4. Vigilancia

Hay dos piezas, y ninguna gasta memoria fija en el VPS:

- **Desde fuera:** el workflow `Vigilancia` (`.github/workflows/uptime.yml`) pide `https://api.kudos.dcerdan.es/api/health` y `https://kudos.dcerdan.es/` cada 15 minutos.
  - `/api/health` responde 200 solo si la base de datos y Redis contestan y la cola no va atrasada; si no, 503 sin más detalle, y el motivo queda en el log de la API (`kudos-dc logs app | grep 'Comprobación de salud'`). `/up` solo dice que Laravel arranca: es lo que miran `deploy.sh` y el *healthcheck* de nginx, para que una cola atrasada no haga fallar un despliegue.
  - Si falla, GitHub avisa por correo a quien modificó por última vez su línea `cron`. Comprueba en *Settings → Notifications → Actions* de tu cuenta que tienes activados los avisos de los workflows fallidos.
  - Las ejecuciones programadas pueden retrasarse y, en un repositorio público, se desactivan tras 60 días sin actividad: se reactivan en *Actions → Vigilancia → Enable workflow*. A mano, *Run workflow*.
- **Desde dentro:** `deploy/monitor.sh`, con cron cada 5 minutos. Comprueba el disco (aviso al 80 %, alarma al 90 %), la memoria disponible (512 y 256 MB), los procesos matados por falta de memoria, la salud de nginx, postgres y redis, y el job listo más viejo de cada cola: más de 15 minutos en `default` indica que el worker está parado; en `catalog` el margen es de 12 horas, porque tras las importaciones nocturnas es normal que haya cola.
  - Avisa por [ntfy](https://ntfy.sh) **solo cuando cambia el estado** de una comprobación: al aparecer el problema, si empeora y al resolverse (los OOM son sucesos sueltos). Si ntfy no responde, lo reintenta en la siguiente ejecución. Lo que no se puede comprobar no cambia el estado.
  - Un OOM del proceso principal puede perderse sin aviso: Docker reinicia el contenedor con el contador del cgroup a cero, y el respaldo (`docker events`) solo guarda los últimos 256 eventos de todos los tipos, unos 6 minutos con los *healthchecks* de producción, y menos si hay otros contenedores en el VPS o durante un despliegue.

**Instalación de `monitor.sh`** (una vez):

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

## 5. Tareas programadas y colas

El `scheduler` lanza las tareas de `Backend/routes/console.php`, que casi siempre encolan jobs, y el `worker` los procesa; cómo se reparten, en [produccion.md](produccion.md) §2. Las horas son UTC.

```bash
kudos-dc exec app php artisan schedule:list         # las tareas y su próxima ejecución
kudos-dc logs scheduler                             # una línea por tarea lanzada
kudos-dc logs -f worker                             # los jobs, procesándose
kudos-dc exec app php artisan queue:failed          # los que han fallado
kudos-dc exec app php artisan queue:retry all       # y para reintentarlos
kudos-dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT queue, count(*) FROM jobs GROUP BY queue;"'
```

**Recálculo manual.** Si `bayes_score` o `quality_score` quedan a 0 (por ejemplo, tras cargar ítems sin pasar por el importador), las colas de votación y los destacados quedan vacíos hasta el siguiente recálculo. Los dos comandos solo encolan:

```bash
kudos-dc exec app php artisan items:recalculate-stats
kudos-dc exec app php artisan items:recalculate-quality
```

**Insignias ya merecidas.** Da a cada persona las que ya se había ganado, sin enviar avisos. Se lanza una vez justo después del despliegue que trae las insignias, y otra cuando se añade una nueva o se baja su objetivo en `config/kudos.php`. Si no, llegarían con la siguiente acción de cada persona y con aviso. Se puede repetir:

```bash
kudos-dc exec app php artisan kudos:award-badges
```

## 6. Reparación de destinos

`catalog:repair-places` limpia los destinos ya cargados. Solo hace falta cuando cambian las reglas del alcance de los destinos:

- retira (pasan a `inactive`, como `catalog:purge-stale`) los destinos que no son destinos (condados, provincias, áreas metropolitanas y municipios de México) y los duplicados (una ciudad y su municipio, con el mismo nombre, el mismo país y a menos de 25 km);
- encola un `ImportCatalogItemJob` por cada destino activo que no tiene foto o, si es una ciudad, no tiene `region`: al reimportar recupera la foto y la región. Lo retirado no se reimporta y sigue inactivo.

Una consulta a WDQS por cada 100 ciudades. Si Wikidata falla, no cambia nada y sale con error: vuelve a lanzarlo más tarde.

```bash
kudos-dc exec app php artisan catalog:repair-places --dry-run   # lista lo que haría sin cambiar nada
kudos-dc exec app php artisan catalog:repair-places
```

Antes de ejecutarlo de verdad, revisa la tabla de retiradas del `--dry-run`. Casos de control: **no** deben salir Filadelfia (Q1345), Esmirna (Q35997) ni Halifax (Q2141), que el alcance conserva a propósito, y **sí** los distritos de Nueva York, los condados y Waukesha (Q370654).

Después, el worker va reimportando (cola `catalog`). Para contar los destinos activos que siguen sin foto: `kudos-dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT count(*) FROM items i JOIN categories c ON c.id = i.category_id WHERE c.slug = '"'"'destinos'"'"' AND i.status = '"'"'active'"'"' AND jsonb_array_length(i.images) = 0;"'`.

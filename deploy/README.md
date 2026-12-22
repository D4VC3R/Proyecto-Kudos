# Despliegue de la API de Kudos en el VPS

Guía para poner en marcha `api.kudos.dcerdan.es` y mantenerla. El frontend sigue en Vercel.

```
Navegador ─► kudos.dcerdan.es ─────► Vercel (React)
          └► api.kudos.dcerdan.es ─► Nginx del host (80/443, TLS)
                                        └► 127.0.0.1:8001 ─► nginx (Docker) ─► app (PHP-FPM)
                                                                 worker (cola) · scheduler · postgres · redis
```

Solo el Nginx del host escucha en internet. Ningún contenedor publica puertos salvo el Nginx
interno, y solo en `127.0.0.1:8001`. Docker escribe sus propias reglas de iptables y se salta
ufw, así que un puerto publicado sin `127.0.0.1:` quedaría abierto aunque el firewall diga lo contrario.

| Fichero | Para qué sirve |
|---|---|
| `Backend/Dockerfile` | Imagen multietapa: `app` (PHP-FPM + código) y `web` (Nginx interno) |
| `Backend/compose.prod.yml` | Stack de producción: nginx, app, worker, scheduler, postgres, redis |
| `Backend/.env.production.example` | Plantilla del `.env.production` (el real nunca se sube) |
| `Backend/docker/prod/` | `php.ini`, pool de PHP-FPM, Nginx interno y entrypoint |
| `deploy.sh` | Despliegue en una orden: pull, copia de la base de datos, descarga de las imágenes de GHCR (o build), migraciones, arranque, comprobación de `/up` y vuelta atrás si falla |
| `deploy/deploy-entry.sh` | Script de entrada de la clave SSH del CI (`command=` en `authorized_keys`): valida el SHA corto y lanza `deploy.sh` |
| `deploy/tests/` | Pruebas de `deploy.sh`, `deploy-entry.sh` y `monitor.sh` con `docker`, `git`, `curl`, `df` y la copia falsos (las ejecuta el CI) |
| `deploy/nginx/api.kudos.dcerdan.es.conf` | Bloque del Nginx del host (se copia a `/etc/nginx`) |
| `deploy/backup-db.sh` | Volcado diario de PostgreSQL con rotación |
| `deploy/backup-storage.sh` | Copia diaria de las imágenes que suben las personas, con rotación (las del catálogo se vuelven a descargar) |
| `deploy/monitor.sh` | Vigilancia cada 5 minutos (disco, memoria, OOM, salud de los contenedores y colas) con avisos por ntfy |
| `deploy/monitor.env.example` | Plantilla de la configuración de `monitor.sh` (el *topic* de ntfy); la real va en `~/.config/kudos/monitor.env` |
| `.github/workflows/uptime.yml` | Comprueba desde GitHub cada 15 minutos que `/api/health` (la API con su base de datos, Redis y la cola) y la portada responden |

Todas las órdenes de Compose llevan `-f compose.prod.yml --env-file .env.production`. Para no
escribirlo cada vez, añade esta función a `~/.bashrc` en el servidor (y `source ~/.bashrc`). Lee
de `.deployed-tag` la etiqueta de las imágenes en marcha: sin ella, `kudos-dc up -d` usaría `main`
y podría cambiar la versión desplegada (en el primer despliegue el fichero aún no existe y se usa `main`):

```bash
kudos-dc() {
    KUDOS_TAG="$(sed -n 's/^current=//p' ~/apps/kudos/.deployed-tag 2>/dev/null)" \
        docker compose -f ~/apps/kudos/Backend/compose.prod.yml --env-file ~/apps/kudos/Backend/.env.production "$@"
}
```

---

## Primera puesta en marcha

### 1. DNS (panel de OVH)

| Registro | Tipo | Valor |
|---|---|---|
| `api.kudos` | A | IPv4 del VPS |
| `api.kudos` | AAAA | IPv6 del VPS (si tiene) |
| `kudos` | CNAME | El que indique Vercel al añadir el dominio (paso 9) |

Comprobar antes de seguir: `dig +short api.kudos.dcerdan.es` debe devolver la IP del VPS.
El registro CAA ya autoriza a Let's Encrypt.

### 2. Correo (nada que hacer por ahora)

El dominio solo tiene el producto de redirecciones de OVH, sin buzones, así que la API no envía
correos:

- `AUTH_EMAIL_VERIFICATION=false`: las cuentas se crean ya verificadas y el frontend lleva
  directamente al login tras registrarse. La funcionalidad sigue en el código, solo apagada.
- `MAIL_MAILER=log`: el correo de "olvidé mi contraseña" no llega a nadie.

Para enviar correos más adelante (y poder encender la verificación), configura un proveedor
SMTP transaccional (Resend, Brevo...), verifica el dominio añadiendo sus registros DNS en OVH,
cambia las variables `MAIL_*` y ejecuta `kudos-dc up -d`. Antes, comprueba desde el VPS que
puede salir por el puerto 587 (`nc -zv smtp.resend.com 587`): algunos proveedores de VPS
bloquean el envío de correo.

### 3. Código

```bash
mkdir -p ~/apps
git clone https://github.com/D4VC3R/Proyecto-Kudos.git ~/apps/kudos
cd ~/apps/kudos/Backend
```

### 4. `.env.production`

```bash
cp .env.production.example .env.production
chmod 600 .env.production          # solo tu usuario puede leerlo
# Contraseña aleatoria de PostgreSQL escrita directamente en el fichero, sin mostrarla en pantalla:
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env.production
nano .env.production
```

En `nano`, rellena `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD`. Para la contraseña del admin puedes usar `openssl rand -hex 16`, y
guárdala en tu gestor de contraseñas. Las contraseñas de desarrollo o de Railway no valen.

Después genera la `APP_KEY`. El primer `run` construye la imagen, así que tarda unos minutos:

```bash
docker compose -f compose.prod.yml --env-file .env.production run --rm --no-deps app php artisan key:generate --show
```

Copia la salida (`base64:...`) en `APP_KEY=` dentro de `.env.production`.

### 5. Desplegar y sembrar

```bash
cd ~/apps/kudos
SKIP_BACKUP=1 ./deploy.sh
```

`SKIP_BACKUP=1` omite la copia previa de la base de datos y es solo para este primer despliegue,
cuando PostgreSQL aún no está en marcha y no hay nada que copiar. Los siguientes la hacen siempre.

La siembra no crea ítems y es rápida: solo categorías, permisos, roles y el
admin (los 50 usuarios de prueba y los votos solo se siembran en local). Después de `./deploy.sh`
(sin `nohup`):

```bash
kudos-dc run --rm app php artisan db:seed --force                # categorías, roles y el admin
kudos-dc run --rm app php artisan catalog:fetch-new --all        # solo encola; el worker importa
# --all omite destinos: su listado (unos 25 min) se hace en el propio proceso del comando
kudos-dc run --rm app php artisan catalog:fetch-new --category=destinos --limit=3000
kudos-dc logs -f worker                                          # Ctrl+C solo deja de mirar
```

Para el paso a Kudos 2.0, o para resetear una base con datos de prueba, sigue el *runbook* de
[../docs/infra/produccion.md](../docs/infra/produccion.md) §5. Los datos son desechables,
pero no lo hagas cuando ya haya usuarios reales.

Comprobación local, antes de tocar Nginx:

```bash
kudos-dc ps                                        # todo "Up", postgres/redis/nginx "healthy"
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8001/up     # 200
sudo ss -tulpn | grep 8001                         # solo 127.0.0.1:8001
```

### 6. Nginx del host

```bash
sudo cp ~/apps/kudos/deploy/nginx/api.kudos.dcerdan.es.conf /etc/nginx/sites-available/api.kudos.dcerdan.es
sudo ln -s /etc/nginx/sites-available/api.kudos.dcerdan.es /etc/nginx/sites-enabled/
sudo nginx -t                    # valida la sintaxis ANTES de aplicar nada
sudo systemctl reload nginx      # reload, no restart: no corta las conexiones de dcerdan.es
curl -s -o /dev/null -w '%{http_code}\n' http://api.kudos.dcerdan.es/up    # 200
```

El bloque **sobrescribe** las cabeceras `X-Forwarded-*` en vez de añadir a las del cliente.
Este Nginx es la puerta de entrada, así que lo que mande el cliente en esas cabeceras no es de
fiar. El throttle del login se calcula por IP, y las URLs firmadas de verificación dependen de
`X-Forwarded-Proto`.

### 7. Certificado

```bash
sudo certbot --nginx -d api.kudos.dcerdan.es
curl -sI https://api.kudos.dcerdan.es/up | head -1      # HTTP/2 200
```

Certbot añade el bloque 443 y la redirección de HTTP a HTTPS **en el fichero de
`/etc/nginx`**, así que a partir de aquí ese fichero tiene más líneas que la copia del
repositorio. Es lo esperado: la copia del repo es el punto de partida, no se vuelve a copiar
encima.

### 8. Copias de seguridad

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

### 9. Vercel

1. **Settings → General → Root Directory**: `Frontend`. `Frontend/vercel.json` incluye un
   `ignoreCommand` que, en las vistas previas, salta el build cuando la rama no cambia `Frontend/`
   respecto a `main` (`docs/frontend/arquitectura.md`, *Vistas previas*).
   Un push a `main` ya no publica producción: lo hace el workflow de despliegue con el *deploy hook*
   (`docs/infra/produccion.md` §7).
2. **Settings → Environment Variables** (Production):
   - `VITE_API_URL` = `https://api.kudos.dcerdan.es/api`
   - `VITE_STORAGE_URL` = `https://api.kudos.dcerdan.es/storage/`
3. **Deployments → Redeploy**. Las variables de Vite se incrustan al construir, así que no
   cambian nada hasta el siguiente build.
4. **Settings → Domains**: añade `kudos.dcerdan.es` y crea en OVH el CNAME que te indique.

CORS solo admite `FRONTEND_URL` (`https://kudos.dcerdan.es`). Si quieres probar antes desde la
URL `*.vercel.app`, añádela separada por coma (`FRONTEND_URL=https://kudos.dcerdan.es,https://xxx.vercel.app`)
y ejecuta `kudos-dc up -d`. El primer valor es el que se usa en los enlaces de los correos.

### 10. Comprobaciones finales

```bash
sudo ss -tulpn                    # nada nuevo en 0.0.0.0 salvo 22, 80 y 443
kudos-dc ps                       # todo arriba, nada reiniciándose
docker stats --no-stream          # dentro del presupuesto (~2,3 GB de límites)
free -h
curl -I https://api.kudos.dcerdan.es/up
curl -s https://api.kudos.dcerdan.es/api/health  # {"data":{"status":"ok"}}
curl -I https://api.kudos.dcerdan.es/.env       # 404
```

Desde el navegador, en `https://kudos.dcerdan.es`:

1. Regístrate: debe llevarte al login con "Cuenta creada. Ya puedes iniciar sesión".
2. Inicia sesión, vota y sube un avatar.
3. Comprueba que la consola no muestra errores de CORS.

### 11. Vigilancia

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

## Operación diaria

| Tarea | Orden |
|---|---|
| Desplegar una versión (la imagen la publica el CI) | Desde tu equipo: `gh release create vX.Y.Z --target main --generate-notes` (el workflow de despliegue pide aprobación, copia la base de datos, despliega y publica el frontend; `docs/infra/produccion.md` §7) |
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
`docs/infra/produccion.md` §1), el pico de memoria de cada contenedor y las tablas más grandes, todo de solo lectura:

```bash
kudos-dc exec -T redis redis-cli INFO | grep -E 'used_memory_human|used_memory_peak_human|evicted_keys|rdb_last_bgsave_status|rdb_last_cow_size'
for s in app worker scheduler postgres redis nginx; do printf '%s ' "$s"; docker exec "kudos-$s-1" cat /sys/fs/cgroup/memory.peak; done
kudos-dc exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT relname, n_live_tup, pg_size_pretty(pg_total_relation_size(relid)) FROM pg_stat_user_tables ORDER BY pg_total_relation_size(relid) DESC LIMIT 12"'
```

Nunca edites ficheros del repositorio en el servidor: el cambio se hace en local, se sube a
`main`, el CI publica sus imágenes en GHCR y se despliega con una release (o a mano con `./deploy.sh <sha-corto>`, que usa
`git pull --ff-only` y falla si encuentra cambios locales). Si los paquetes de GHCR son privados,
antes hace falta `docker login ghcr.io` (ver `docs/infra/produccion.md` §6).

`POSTGRES_PASSWORD` solo se aplica la primera vez que se crea el volumen. Si cambias
`DB_PASSWORD` más adelante, hay que cambiarla también dentro de PostgreSQL (`ALTER USER`).

## Tareas programadas y colas

El servicio `scheduler` ejecuta `php artisan schedule:work` (128M) y lanza las tareas de
`Backend/routes/console.php`, que encolan jobs en la cola `catalog` o `default`, salvo las purgas de
notificaciones y jobs fallidos, que son `DELETE` directos. El `worker` (512M, con
`memory_limit` de 384M) escucha `--queue=default,catalog` y atiende siempre antes `default` (correos y
avisos de estreno de la wishlist). Los avatares y las imágenes de las propuestas no pasan por la cola: se procesan en `app`.

Tareas actuales, en UTC:

- `notifications:prune`: cada día a las 02:40.
- `queue:prune-failed --hours=720`: cada día a las 02:50.
- `items:recalculate-stats`: cada día a las 03:00.
- `items:recalculate-quality`: los lunes a las 03:30.
- `catalog:fetch-new --all`: cada día a las 04:00.
- `catalog:refresh`: cada día a las 05:00.
- `catalog:purge-stale`: los domingos a las 05:30.
- `wishlist:notify-releases`: cada día a las 06:00.

Cómo comprobarlo:

```bash
kudos-dc ps                                         # scheduler y worker "Up"
kudos-dc exec app php artisan schedule:list         # las nueve tareas con su próxima ejecución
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

## Duración de la siembra y la importación

La siembra tarda segundos: no crea ítems. Lo que tarda es la importación inicial del catálogo, que
hace el worker y limita Wikimedia; las cifras están en el paso 8 del *runbook* de
[../docs/infra/produccion.md](../docs/infra/produccion.md) §5.

Consumo en reposo medido con `docker stats`: unos 170 MB en total (nginx 10, app 29, worker 33,
postgres 90, redis 7). Los límites de `compose.prod.yml` son techos, no reservas.

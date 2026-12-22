# Producción

**Los agentes no ejecutan nada en producción (R10).** Preparan los cambios en el repositorio y redactan *runbooks* que ejecuta el humano. La guía de despliegue existente está en [../../deploy/README.md](../../deploy/README.md).

## 1. Infraestructura

- VPS (OVH) de 4 GB compartido; Kudos dispone de ~2–2,5 GB, 2 vCores y 40 GB de disco.
- Frontend en Vercel (`kudos.dcerdan.es`); API en el VPS (`api.kudos.dcerdan.es`).
- Vigilancia: el *workflow* `.github/workflows/uptime.yml` comprueba `/api/health` (la API con su base de datos, Redis y la cola) y la portada cada 15 minutos (GitHub avisa si falla), y `deploy/monitor.sh`, con cron en el VPS, avisa por ntfy del disco, la memoria, los OOM, la salud de los contenedores y las colas ([deploy/README.md](../../deploy/README.md) §10).
- La función `Frontend/api/meta.js` lee `VITE_API_URL` y `VITE_STORAGE_URL` en tiempo de ejecución: deben estar definidas en los entornos *Production* y *Preview* de Vercel.
- `Backend/compose.prod.yml` (proyecto `kudos`; ancla `x-laravel: &laravel` compartida por `app`, `worker` y `scheduler`):

| Servicio | Función | Memoria |
|---|---|---|
| `nginx` | Servidor web interno | 64M |
| `app` | PHP-FPM (`memory_limit` 512M, hasta 5 procesos) | 1G |
| `worker` | `queue:work --queue=default,catalog` (cola en la **base de datos**: `QUEUE_CONNECTION=database`; `memory_limit` 384M) | 512M |
| `scheduler` | `schedule:work` (solo encola) | 128M |
| `postgres` | Base de datos | 512M |
| `redis` | Caché (las sesiones van a la base de datos, `SESSION_DRIVER`); `maxmemory 64mb`, `allkeys-lru` | 128M |

Cada servicio tiene `memswap_limit` igual a su límite de memoria, así que no puede usar *swap* aunque el VPS la tenga (dentro del contenedor, `memory.swap.max` vale 0). Sin él, Docker le dejaría usar además otro tanto de *swap*, y el presupuesto de 2,3 GB podría llegar a 4,6 GB entre memoria y *swap*. Así, un servicio que se pasa falla rápido y deja rastro (`docker events --filter event=oom`) en vez de volver lento todo el VPS. Si se cambia un límite, `memswap_limit` cambia con él.

- **Redis con LRU:** al llenarse los 64 MB de `maxmemory`, Redis expulsa cualquier clave. Casi todo es caché que se puede volver a calcular (Wikidata y Wikipedia, 7 días; las listas de similares, unos 3,1 KB cada una durante 24 h, `discovery.similar.cache_hours`), pero también están ahí los contadores diarios de votos (`KudosService`): si se expulsa uno, ese usuario vuelve a cobrar la recompensa completa ese día. El peligro son los similares: si un rastreador recorriera las 26.000 fichas en 24 horas, ocuparían unos 82 MB. El contenedor tiene 128M, el doble de `maxmemory`, porque la copia RDB (`--save 60 1`) hace un *fork* que puede llegar a duplicar la memoria y los búferes de los clientes van por encima de `maxmemory`.

  **Margen medido en el VPS** (14-12-2026, con la versión desplegada entonces): 6,4 MB en uso, un pico de 8,1 MB, `evicted_keys` a 0, la última copia RDB correcta y 1,4 MB de copia en escritura (`rdb_last_cow_size`). Hay margen de sobra y no se cambia nada. Los cambios posteriores (recomendaciones agrupadas, similares en frío) usan las mismas claves con el mismo tamaño y las mismas horas. Conviene repetir la medida ([../../deploy/README.md](../../deploy/README.md), «Lo que crece») cuando crezcan el tráfico o el catálogo. Si `evicted_keys` pasa de 0, o el pico más `rdb_last_cow_size` se acerca a 128 MB, se sube el contenedor a 192M (y `memswap_limit` con él) o se bajan las horas de la caché de similares.
- **Compresión gzip:** la hace el Nginx interno (`Backend/docker/prod/nginx.conf`) para `application/json` y los demás tipos de texto (`text/html` siempre), con nivel 5, `gzip_proxied any` y `Vary: Accept-Encoding`. Las imágenes no se comprimen: son WebP. El JSON pesa unas 6 veces menos (`GET /home`, de 79,5 a 12,9 kB). El mínimo de 1 kB (`gzip_min_length`) solo se aplica a los ficheros de `public/`: las respuestas de PHP llegan sin `Content-Length` y se comprimen todas. El Nginx del host no necesita cambios: con `proxy_http_version 1.1` reenvía `Accept-Encoding` al interno y deja pasar la respuesta ya comprimida sin volver a comprimirla (comprobado en local con un proxy delante). Entra en producción con el siguiente despliegue de `kudos-web`. Después, **el humano lo comprueba** (R10):

  ```bash
  # Desde cualquier máquina: debe salir "Content-Encoding: gzip" y "Vary: Accept-Encoding"
  curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip' https://api.kudos.dcerdan.es/api/home | grep -i -E '^(content-encoding|vary):'
  # Sin Accept-Encoding, la respuesta va sin comprimir (no debe salir Content-Encoding)
  curl -s -o /dev/null -D - https://api.kudos.dcerdan.es/api/home | grep -i '^content-encoding:'
  # En el VPS, si no sale comprimida: qué hace el Nginx del host con gzip y con Accept-Encoding
  sudo nginx -T 2>/dev/null | grep -n -i -E 'gzip|gunzip|accept-encoding'
  ```

  Si el Nginx del host tiene `proxy_set_header Accept-Encoding ""` o `gunzip on` para este sitio, anula la compresión del interno y hay que quitarlo.

  **BREACH:** no se excluye ninguna ruta de gzip, porque ninguna respuesta lleva en el cuerpo un secreto fijo. El login ya no devuelve ningún token, y el código de recuperación que devuelven `register`, `recover` y `profile/recovery-code` es distinto en cada respuesta. Con la autenticación por cookie ([ADR 0007](../adr/0007-cookie-sanctum.md)), `XSRF-TOKEN` y la sesión van en cabeceras (`Set-Cookie`/`Cookie`), que gzip no comprime, y además son `SameSite=lax`. Hay que revisarlo si una respuesta llega a incluir en el cuerpo un secreto que se repite (un token CSRF en el JSON, una clave, un enlace firmado) junto a una entrada que el usuario controla y que se refleja, o si con cookie hay peticiones GET autenticadas que reflejan esa entrada. En ese caso, esas rutas se excluyen con un `location` exacto que repita el bloque FastCGI con `gzip off`: `gzip` no admite variables, y un `location` normal no basta, porque `try_files` redirige internamente a `/index.php`.

## 2. Servicios de `compose.prod.yml`

- **Servicio `scheduler`:**
  - `<<: *laravel`;
  - `command: ["php", "artisan", "schedule:work"]`;
  - 128M y `stop_grace_period: 30s`.

  `schedule:work` ejecuta cada tarea **dentro de este contenedor**, así que las tareas programadas solo encolan jobs (`Schedule::job(...)`, o comandos que recorren IDs y despachan). El trabajo va al worker. Las únicas excepciones son las purgas (`notifications:prune`, `imports:prune`, `queue:prune-failed`, `connection-breaks:prune`, `conversations:prune` y `reported-messages:prune`): son sentencias directas que no cargan filas en memoria.
- **Worker:**
  - `command: ["php", "-d", "memory_limit=384M", "artisan", "queue:work", "--queue=default,catalog", "--tries=3", "--backoff=60", "--max-time=3600"]`. `default` (avisos de estreno de la wishlist) tiene prioridad sobre `catalog` (importaciones, imágenes del catálogo y recálculos). Los avatares y las imágenes de las propuestas no pasan por la cola: se procesan en `app` durante la petición (`dispatchSync`);
  - los jobs del catálogo declaran `$tries`, `$backoff` y `$timeout` (120 s), que prevalecen sobre las opciones del comando; `retry_after` de la cola es 180;
  - `memory_limit` de 384M solo en el worker (el de la imagen es 512M, el que usa `app`), por debajo de los 512M del contenedor: con una imagen enorme aborta PHP y deja *Allowed memory size … exhausted* en el log. Con 512M en los dos, el sistema mataba el proceso (`OOMKilled`) antes de que PHP escribiera nada. En los dos casos el proceso termina, Docker lo reinicia y el job se reintenta hasta agotar sus intentos;
  - 512M.
- **Presupuesto de memoria** (comentado en la cabecera): postgres 512M + app 1G + worker 512M + scheduler 128M + redis 128M + nginx 64M ≈ 2,3 GB. Si el humano dice que no cabe, se propone bajar `app` a 768M y `pm.max_children` (`docker/prod/`) en proporción, pero **se consulta**, no se decide.
- **Rotación de logs:** el ancla `x-logging: &default-logging` (`json-file`, `max-size` 10m, `max-file` 3) se aplica a los 6 servicios (`app`, `worker` y `scheduler` la heredan de `x-laravel`), sin depender del `daemon.json` del VPS. Cumple lo que promete `/privacidad` (los logs llevan IP). Se aplica al recrear los contenedores (`docker compose up -d`, que ya hace `deploy.sh`); los agentes no tocan el VPS.
- Nada de LibreTranslate ni de otros servicios pesados.

## 3. Variables de entorno

Las propias de Kudos. Van vacías en `Backend/.env.example` y `Backend/.env.production.example`, y se leen en `config/catalog.php` y `config/kudos.php`. Las de la sesión (`SESSION_*` y `SANCTUM_STATEFUL_DOMAINS`) son de Laravel y no son secretas: van con su valor en las dos plantillas.

| Variable | Uso |
|---|---|
| `CATALOG_USER_AGENT` | User-Agent identificativo (Wikimedia, OSM). Por ejemplo, `KudosBot/1.0 (+https://kudos.dcerdan.es; contacto@dominio)` |
| `TMDB_API_TOKEN` | Token v4 (Bearer); lo da de alta el humano |
| `CATALOG_IMPORT_LIMIT` | Máximo de ítems **nuevos** por categoría en `catalog:fetch-new` (50 en local, 300 en producción); los que ya existen no cuentan |
| `CATALOG_REFRESH_BATCH` | Ítems que encola cada `catalog:refresh` diario; vacía = 2000. `fetch-new` solo trae nuevos (hasta ~600 de TMDB y ~300 juegos al día hasta agotar sus listados) y todos cumplen 150 días en la misma ventana de ~30 días: el pico llega a ~900 refrescos al día. A largo plazo bastan ~170; el resto es para los títulos que crean las importaciones de valoraciones |
| `LEGAL_CONTACT_EMAIL` | Correo de contacto legal (se lee en `config/kudos.php`): se publica en `GET /api/legal` y se muestra en `/aviso-legal` y `/privacidad`, y es la vía de reclamación que reciben los autores cuando se oculta o borra su contenido. **Lo elige el humano**: debe ser un buzón que reciba correo. Vacío, el aviso al autor no incluye la vía de reclamación |
| `KUDOS_AUTH_PER_MINUTE` | Peticiones por IP y minuto del limitador `auth`, compartido por `register`, `login` y `recover` (se lee en `config/kudos.php`); vacía = 6. Cuenta también los logins correctos: si muchos usuarios entran a la vez desde la misma IP (un aula, una presentación), súbela en `.env.production` y recrea el servicio `app` con `kudos-dc up -d app` (la función de [deploy/README.md](../../deploy/README.md), que mantiene la etiqueta en marcha de `.deployed-tag`; `dc` usaría `main`), sin desplegar código: el *entrypoint* regenera la caché de configuración al arrancar. Vacía, no entera o menor que 1 = 6 |
| `KUDOS_REGISTRATIONS_PER_DAY` | Cuentas nuevas por IP y día (se lee en `config/kudos.php`). Solo cuentan los registros completados. Vacía, no entera o menor que 1 = 20. Se sube igual que `KUDOS_AUTH_PER_MINUTE` si muchas personas se registran desde la misma IP |
| `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET` | Twitch/IGDB (proveedor de videojuegos). La Steam Store API no lleva clave |
| `KUDOS_TAG` | Etiqueta de las imágenes de GHCR (`kudos-api` y `kudos-web`) que usa `compose.prod.yml`: el SHA corto del commit o `main` (por defecto). La fijan `deploy.sh` y la función `kudos-dc`; **no va en los `.env`** ni en sus plantillas (§6) |
| `SESSION_DRIVER` | `database`: las sesiones van a la tabla `sessions`, que tiene índice en `user_id` y permite listar y cerrar las de un usuario (con Redis no se pueden buscar por usuario). Se lee en `config/session.php`, como las tres siguientes. Desde el paso 2 de la [ADR 0007](../adr/0007-cookie-sanctum.md), la SPA pide `/sanctum/csrf-cookie` al cargar, que pasa por el *middleware* `web` y abre una sesión anónima (una fila sin `user_id`) por navegador; se reutiliza mientras no caduque (`SESSION_LIFETIME`) y las caducadas las borra la lotería de `config/session.php` (2 de cada 100 peticiones). Desde el paso 3, el login la regenera y la deja a nombre del usuario (`user_id`), y cerrar todas las sesiones de un usuario borra sus filas |
| `SESSION_DOMAIN` | `.kudos.dcerdan.es`: la cookie de sesión y la `XSRF-TOKEN` valen para la API y el frontend, y el frontend puede leer la segunda. **Nunca `.dcerdan.es`**: se compartirían con cualquier otra web bajo ese dominio. En local, `null` |
| `SESSION_SECURE_COOKIE` | `true`: la cookie solo viaja por HTTPS (el *proxy* ya es de confianza, `trustProxies`). En local, `false` |
| `SANCTUM_STATEFUL_DOMAINS` | Hosts del frontend, separados por comas y sin esquema, cuyas peticiones autenticará Sanctum con la cookie de sesión (se lee en `config/sanctum.php`). En producción, `kudos.dcerdan.es`; en local hace falta el puerto (`localhost:5174`, …), porque el valor por defecto lo omite |
| `SKIP_BACKUP`, `HEALTH_URL`, `HEALTH_RETRIES`, `HEALTH_DELAY` | Variables opcionales de `deploy.sh` (por defecto: sin definir, `http://127.0.0.1:8001/up`, 24 y 5 s). `SKIP_BACKUP=1` omite la copia previa y es solo para el primer despliegue; las otras tres ajustan la comprobación de `/up`. Son del script: **no van en los `.env`** ni en sus plantillas (§6) |

**Sobran en el servidor.** Desde que la aplicación no envía correos, nada lee `AUTH_EMAIL_VERIFICATION`, las `MAIL_*`, `AUTH_PASSWORD_BROKER` ni `AUTH_PASSWORD_RESET_TOKEN_TABLE`. Se pueden borrar de `.env.production` en cualquier momento: sin ellas, una imagen anterior tampoco verifica cuentas ni envía correos.

## 4. Copia de seguridad de imágenes

`deploy/backup-storage.sh` hace un `tar.gz` en `~/backups/kudos`, con la misma rotación que los volcados (`RETENTION_DAYS`, 7 días). Desde el 11-12-2026 copia solo lo que suben las personas: `avatars/`, `proposals/`, `categories/` y las imágenes de las fichas sin fuente de catálogo. Las del catálogo ocupaban ya 2,3 GB y se pueden volver a descargar (`deploy/README.md` §7). Con `STORAGE_SCOPE=all` copia el volumen entero. El `tar` corre en un contenedor efímero de `kudos-api:latest` (`--pull never`, `--network none`, volumen `:ro`). Antes de copiar comprueba que el volumen existe, y después que el gzip está entero. La instalación, la línea de cron (03:45, después de `backup-db.sh`) y la restauración están en `deploy/README.md` §7; en el VPS lo instala el humano.

## 5. *Runbook*: puesta en marcha desde cero

Rehace producción con el esquema limpio y el catálogo importado de nuevo (es como se puso en marcha Kudos 2.0, el 03-12-2026). Lo ejecuta el humano; ningún agente (R10). **Borra todos los datos:** `migrate:fresh` vacía la base de datos y, con ella, cierra todas las sesiones y revoca los tokens. Solo tiene sentido si los datos son de prueba o hay una copia que se va a restaurar.

**Ventana:** fuera de 02:00–06:00 UTC (tareas programadas) y de las copias del host (03:30 y 03:45, hora del host). Conviene empezar pronto: destinos ocupa al worker más de 1 hora.

**1. Variables.** En `Backend/.env.production` (§3): `TMDB_API_TOKEN`, `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET`, `CATALOG_USER_AGENT` (con un correo real), `CATALOG_IMPORT_LIMIT=300`, `LEGAL_CONTACT_EMAIL` (un buzón que reciba correo), `SEED_ADMIN_NAME` (el nombre de usuario del administrador), `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD` (sin ellas, `UserSeeder` falla). Comprueba que no falta ninguna, sin mostrar valores, desde `~/apps/kudos/Backend` (no debe salir ninguna línea con `<`):

```bash
diff <(grep -o '^[A-Z_]*=' .env.production.example | sort) <(grep -o '^[A-Z_]*=' .env.production | sort)
```

En Vercel, `VITE_API_URL` y `VITE_STORAGE_URL` en *Production* y *Preview* (§1 y `deploy/README.md` §8).

**2. Pausar el despliegue de Vercel (solo si hay usuarios).** Sirve para que nadie vea el frontend nuevo contra la API antigua durante la ventana; sin usuarios activos se puede omitir. El ajuste "Auto-assign Custom Production Domains" no está en Settings → Environments → Production: búscalo en Settings → Git o en el menú ⋯ del despliegue. Al desactivarlo, el *push* a `main` construye el despliegue, pero no lo asigna a `kudos.dcerdan.es` hasta que lo promuevas. No sirve el "Ignored Build Step" del panel, porque lo anula el `ignoreCommand` de `Frontend/vercel.json`. Para comprobarlo, antes del *push* anota el *bundle* servido:

```bash
curl -s https://kudos.dcerdan.es/ | grep -o 'assets/index-[^"]*\.js'
```

Tras el *push*, el despliegue nuevo aparece en Deployments sin el dominio asignado, y el mismo `curl` devuelve el mismo nombre.

**3. Copias.** En el VPS, y comprueba que las dos imprimen "OK":

```bash
~/apps/kudos/deploy/backup-db.sh
~/apps/kudos/deploy/backup-storage.sh
```

**4. Código en `main`.** Lo que se va a desplegar está fusionado en `main` por su PR.

**5. Despliegue.** En el VPS: `cd ~/apps/kudos && ./deploy.sh` (*pull*, *build*, `migrate --force` y `up -d`). Si falla en `migrate` por los datos heredados, la imagen ya está construida: sigue con el paso 6 y, al acabar el paso 7, ejecuta `dc up -d --remove-orphans`.

**6. Reset.**

```bash
cd ~/apps/kudos/Backend
dc() { docker compose -f compose.prod.yml --env-file .env.production "$@"; }

# Parar worker y scheduler: que ningún job ni tarea programada se ejecute mientras se rehace el esquema
dc stop worker scheduler
# Esquema limpio: 4 categorías activas sin portada, permisos, roles y el admin.
# Sin usuarios de prueba, ítems, propuestas ni votos (esos solo se siembran en local)
dc run --rm app php artisan migrate:fresh --seed --force
# Vaciar las imágenes. categories/* incluye las portadas sembradas categories/{slug}/seed/ y las carpetas
# de las categorías retiradas, porque ninguna fila las referencia ya
dc run --rm app sh -c 'cd storage/app/public && rm -rf items/* proposals/* avatars/* categories/*'
```

**7. Caché y arranque.** Las colas de votación (6 h) guardan IDs de ítems que ya no existen:

```bash
dc run --rm app php artisan cache:clear
dc start worker scheduler
```

**8. Importación inicial.** El primer comando (películas, series y videojuegos) solo encola; `destinos` no entra en `--all` y hace su listado en el propio proceso del comando:

```bash
dc run --rm app php artisan catalog:fetch-new --all --limit=300
dc run --rm app php artisan catalog:fetch-new --category=destinos --limit=3000
dc logs -f --tail=100 worker                        # Ctrl+C solo deja de mirar
```

- El límite cuenta solo los ítems nuevos: relanzar un comando (por ejemplo, destinos tras un corte) solo importa lo que falta. Como todo lo importado cumple 150 días en la misma ventana, `catalog:refresh` tendrá un pico de hasta ~900 refrescos al día unos 150 días después (`CATALOG_REFRESH_BATCH`, 2000 por defecto, lo cubre).
- Duración: el trabajo lo hace el worker y lo limita Wikimedia (150 peticiones por minuto). Steam va a 1 petición cada 2 s, así que 300 juegos tardan al menos 10 minutos. El listado de destinos (unas 200 consultas SPARQL, una por país, con una pausa entre ellas) tarda unos 25 minutos; encola unos 2.100 jobs, y el worker tarda más de 1 hora en procesarlos.
- Si al final sale "no se pudieron listar las ciudades de algunos países de destinos", vuelve a lanzar el mismo comando: reimporta sin duplicar.
- Los fallos se reintentan con `dc exec app php artisan queue:retry all`.
- Las fotos llegan con retraso: cada importación encola su `DownloadItemImagesJob` al final de la misma cola `catalog`, y el worker la procesa en orden. Tras una importación grande, las fichas pueden pasar horas sin portada hasta que el worker llega a sus descargas.

**9. Comprobaciones:**
- `curl -s https://api.kudos.dcerdan.es/api/categories` devuelve 4 categorías, en este orden: `peliculas`, `series`, `videojuegos` y `destinos`. Todas con `image: null` y `attribute_schema`, y `destinos` con `has_catalog_provider: false`. Para verlo de un vistazo (`Controller::respondData` envuelve la lista en `data`): `| python3 -c 'import json,sys; [print(c["slug"], c["image"]) for c in json.load(sys.stdin)["data"]]'`.
- `dc exec app php artisan schedule:list` muestra 13 tareas (la cifra sale de `grep -c "Schedule::" Backend/routes/console.php`): `affinities:recalculate` (02:00), `conversations:prune` (02:30), `reported-messages:prune` (02:35), `notifications:prune` (02:40), `imports:prune` (02:45), `queue:prune-failed --hours=720` (02:50), `connection-breaks:prune` (02:55), `items:recalculate-stats` (03:00), `items:recalculate-quality` (lunes, 03:30), `catalog:fetch-new --all` (04:00), `catalog:refresh` (05:00), `catalog:purge-stale` (domingos, 05:30) y `wishlist:notify-releases` (06:00).
- La cola está vacía y sin fallos: `dc exec app php artisan queue:failed` y `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT queue, count(*) FROM jobs GROUP BY queue;"'`.
- Recuento por categoría (el umbral 40 es `catalog.min_quality_for_discovery`):
  `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT c.slug, count(i.id) AS items, count(i.description) AS con_descripcion, count(*) FILTER (WHERE i.quality_score >= 40) AS sobre_umbral FROM categories c LEFT JOIN items i ON i.category_id = c.id GROUP BY c.slug ORDER BY c.slug;"'`
- Descripción por fuente (`steam` con `?l=english` en la URL es el inglés de respaldo):
  `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT c.slug, COALESCE(i.description_source, '"'"'sin descripcion'"'"') AS fuente, count(*) FROM items i JOIN categories c ON c.id = i.category_id GROUP BY 1, 2 ORDER BY 1, 3 DESC;"'`
- El volumen del log de moderación existe: `docker volume ls | grep kudos_storage-logs`.

**10. Reanudar Vercel.** En Deployments, el último despliegue de *Production* de `main` → ⋯ → Promote, y vuelve a activar "Auto-assign Custom Production Domains". Comprobaciones: el `curl` del paso 2 devuelve otro nombre de *bundle*; en `https://kudos.dcerdan.es` salen las 4 categorías y las fichas muestran las atribuciones; la pestaña de red llama a `api.kudos.dcerdan.es` y la consola no muestra errores de CORS.

**Ruta de las imágenes:** la raíz del disco `public` es el volumen `kudos_storage-public`, montado en `/var/www/html/storage/app/public` en `app`, `worker` y `scheduler` (en `nginx`, solo lectura); el `WORKDIR` de la imagen `app` es `/var/www/html`, así que `storage/app/public/…` dentro de `dc run --rm app sh -c '…'` es correcto. Dentro hay `items/{categoría}/{id}/` (de propuestas aceptadas y del importador), `proposals/` y `avatars/`. `categories/` queda vacía: ya no hay portadas de categoría.

**Logs:** `storage-logs` es un volumen con nombre del ancla `x-laravel` (`app`, `worker` y `scheduler`), así que sobrevive a `deploy.sh`, a `migrate:fresh` y al paso 6. En él están `moderation/` (30 días) y `security/` (90 días); `LOG_CHANNEL=stderr` solo afecta al canal por defecto. Este *runbook* no lo borra.

**Si algo sale mal:** restaurar el volcado y las imágenes como en `deploy/README.md` §7 (restaurar las imágenes no borra los archivos nuevos). Mientras no se promueva el despliegue, el dominio sigue sirviendo el frontend anterior.

`VoteSeeder` y `VolumeSeeder` se niegan a ejecutarse fuera de local (fallan con "… solo se ejecuta en local…"), y `UserSeeder` solo crea los 50 usuarios de prueba en local: en producción la base queda con el admin como único usuario.

## 6. Imágenes en GHCR

El VPS ya no compila: descarga las imágenes que el CI construyó y probó.

- **Publicación.** `.github/workflows/images.yml` se lanza cuando el workflow `Tests` termina en verde tras un push a `main` (espera a todos sus jobs, incluido el de scripts). Construye para `linux/amd64` y publica `ghcr.io/d4vc3r/kudos-api` (etapa `app`, la usan app, worker y scheduler) y `ghcr.io/d4vc3r/kudos-web` (etapa `web`, el nginx interno), cada una con el SHA corto (7 caracteres) del commit y con `main`. Las *actions* van por SHA y el `GITHUB_TOKEN` solo lleva `contents: read` y `packages: write`.
- **Etiquetas disponibles**, con `gh` (el paquete se llama `kudos-api` o `kudos-web`; en una cuenta de organización, `/orgs/<org>/…`):

  ```bash
  gh api /users/D4VC3R/packages/container/kudos-api/versions --jq '.[] | {created_at, tags: .metadata.container.tags}'
  ```

- **Despliegue** (`deploy.sh`, desde `~/apps/kudos`; lo ejecuta el humano o el *workflow* de despliegue, §7; R10):
  - `./deploy.sh <etiqueta>`: `git pull`, copia de la base de datos (`deploy/backup-db.sh`; si falla, no se sigue), `docker compose pull app nginx` con esa etiqueta, migraciones, arranque y comprobación de `/up`. Acepta el SHA corto, el SHA completo (lo acorta a 7) o `main`.
  - `./deploy.sh` sin etiqueta: construye las imágenes en el servidor (primer despliegue del *runbook* §5), y las etiqueta `main`. En ese primer despliegue aún no hay base de datos que copiar: `SKIP_BACKUP=1 ./deploy.sh`.
  - Tras arrancar, comprueba `http://127.0.0.1:8001/up` con reintentos (24 de 5 s por defecto, porque el *entrypoint* genera las cachés al arrancar). Si no responde, o si `docker compose up -d` falla (con etiqueta), vuelve a la etiqueta que estaba en `.deployed-tag`, avisa de que **las migraciones no se han deshecho** y sale con error. Si no hay una versión anterior distinta, solo avisa y sale con error.
  - Guarda en `~/apps/kudos/.deployed-tag` la etiqueta desplegada (`current=`) y la anterior (`previous=`), solo después de que `/up` responda. Para volver atrás a mano: `./deploy.sh <anterior>`. La función `kudos-dc` (`deploy/README.md`) lee ese fichero para usar siempre la versión en marcha.
  - Antes de migrar comprueba que están las dos imágenes; tras migrar con éxito, deja `kudos-api:latest` apuntando a la desplegada (lo usa `backup-storage.sh`, §4): si las migraciones fallan, sigue apuntando a la versión en marcha. Al terminar borra las etiquetas descargadas que no sean la desplegada, la anterior ni `main`.
- **Paquete privado.** Si los paquetes de GHCR son privados, el VPS necesita `docker login ghcr.io` con un token personal de solo lectura (`read:packages`). Si son públicos (como ahora), no hace falta nada.
- **Scripts en el CI.** El job «Scripts (shellcheck y deploy.sh)» de `tests.yml` pasa `shellcheck` sobre `deploy.sh`, `deploy/*.sh`, `deploy/tests/*.bash`, `Frontend/scripts/vercel-ignore-build.sh`, `Frontend/scripts/perf/measure.sh` y `Frontend/scripts/tests/*.bash`, y ejecuta `deploy/tests/run-deploy-script-test.bash`, que prueba `deploy.sh` con `docker`, `git`, `curl` y la copia de la base de datos falsos (con y sin etiqueta, SHA completo, etiqueta inválida, `.deployed-tag`, el orden del `git pull`, la copia antes de migrar, que no se migra si la copia falla o la etiqueta no existe, los reintentos de `/up`, la vuelta atrás y `SKIP_BACKUP`), y `deploy/tests/run-deploy-entry-test.bash`, que prueba el script de entrada SSH (§7), además de `Frontend/scripts/tests/run-vercel-ignore-test.bash`, que prueba el *Ignored Build Step* de Vercel con clones superficiales, y `Frontend/scripts/tests/run-measure-test.bash`, que prueba la medición de rendimiento con el puerto del servidor de desarrollo ocupado ([frontend/rendimiento.md](../frontend/rendimiento.md) §5). Como `images.yml` espera a `Tests`, un fallo ahí también bloquea la publicación.

## 7. Despliegue automatizado

Desplegar es decisión del humano: no hay despliegue en cada fusión a `main`, y los agentes no lanzan el *workflow* ni crean *releases* (R10).

**Flujo** (`.github/workflows/deploy.yml`, workflow `Despliegue`):

1. Se dispara al publicar una *release* `v*` o con `workflow_dispatch` (entrada `ref`: etiqueta de git o SHA).
2. El job `check` resuelve la referencia a un commit, comprueba que está en `main`, que el workflow `Tests` terminó en verde para ese commit con un push a `main` y que existen en GHCR las dos imágenes con su SHA corto (solo se publican las de los commits que llegan a `main` con un push, §6).
3. El job `deploy` espera la aprobación del entorno `production`. Después se conecta por SSH y envía solo el SHA corto, que `deploy/deploy-entry.sh` valida y pasa a `deploy.sh` (copia, migración, `/up` y vuelta atrás, §6).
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

**Si una migración rompe.** Volver a la imagen anterior no deshace las migraciones. Si el esquema queda a medias o la versión anterior falla con el esquema nuevo, restaura la copia que `deploy.sh` hizo justo antes de migrar (la última de `~/backups/kudos`; orden en `deploy/README.md` §7). Por eso las migraciones han de ser compatibles hacia atrás (*expand/contract*, `docs/guia-agentes.md` R5).

**Configuración** (la hace el humano):

- En `~/.ssh/authorized_keys` del VPS, la clave de despliegue solo puede lanzar el script de entrada: `command="/home/<usuario>/apps/kudos/deploy/deploy-entry.sh",restrict ssh-ed25519 AAAA… kudos-deploy`.
- En GitHub, el entorno `production` con aprobación obligatoria y limitado a la rama `main` y a las etiquetas `v*`, y en él los *secrets* `DEPLOY_SSH_KEY` (clave privada), `DEPLOY_HOST` (`usuario@servidor`), `DEPLOY_KNOWN_HOSTS` (la línea del servidor para `known_hosts`) y `VERCEL_DEPLOY_HOOK_URL`.
- En Vercel, un *deploy hook* para la rama `main`, cuya URL va en el *secret* anterior.

**Cambios en `Frontend/vercel.json`.** `git.deploymentEnabled.main: false` impide que cada push a `main` publique producción (solo afecta a los despliegues por commit; las vistas previas de los PR siguen igual). El *deploy hook* sí construye, pero el `ignoreCommand` (`scripts/vercel-ignore-build.sh`) se ejecuta también en sus builds y lo cancelaría cuando `main` no cambia `Frontend/`: por eso en producción construye siempre, y en las vistas previas solo si la rama cambia `Frontend/` respecto a `main` ([frontend/arquitectura.md](../frontend/arquitectura.md), *Vistas previas*). El frontend de producción solo se publica con el *deploy hook*, al final de un despliegue.

## 8. Reparación de destinos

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

## 9. SEO e indexación

Qué sirve cada cosa en `kudos.dcerdan.es`:
- `/robots.txt`: archivo estático de `Frontend/public/`. Bloquea la API (salvo `/api/share-image`, la imagen que piden las redes) y las rutas privadas de la SPA (cuenta, administración, `/buscar`, propuestas y votación) y termina con `Sitemap: https://kudos.dcerdan.es/sitemap.xml`. No bloquea `/404`: Google debe poder ver su `noindex`.
- `/sitemap.xml`: `vercel.json` lo reescribe a `https://api.kudos.dcerdan.es/api/sitemap.xml`, así que **la URL de la API está fijada en `vercel.json`**; si cambia el dominio de la API, edítala allí. Lo genera `SitemapService` con la portada, las categorías, las fichas con al menos `seo.index.min_votes` votos (las demás llevan `noindex`), las listas públicas y los perfiles públicos; se cachea 6 horas (`config/seo.php`), así que una ficha nueva puede tardar hasta ese tiempo en aparecer.
- Las URL del *sitemap* salen de `config('app.frontend_url')`, el **primer** valor de `FRONTEND_URL`: en producción debe ser `https://kudos.dcerdan.es` (ya lo es en `.env.production.example`). Si fuera otro, el *sitemap* apuntaría a un dominio equivocado.
- La portada y las categorías, para los rastreadores: la regla de `vercel.json` de las categorías **tiene fijados los 4 slugs** (`peliculas`, `series`, `videojuegos` y `destinos`). Una categoría nueva necesita añadir su slug a esa regla (y, para el resto de rutas, nada más).
- La SPA se publica como `app.html` (no como `index.html`) para que la regla de `/` se aplique; los navegadores reciben `app.html` en cualquier ruta que no sea un archivo.

Comprobaciones tras desplegar (el *user-agent* de Googlebot activa la función `api/meta.js`):

```bash
curl -s -A Googlebot https://kudos.dcerdan.es/ | grep -E '<title>|description|ld\+json|<h1>'    # título, meta, JSON-LD y enlaces en #root
curl -s -A Googlebot https://kudos.dcerdan.es/peliculas | grep -E '<title>|description|ld\+json|<h1>'
curl -sI https://kudos.dcerdan.es/robots.txt | grep -i content-type       # text/plain
curl -sI https://kudos.dcerdan.es/sitemap.xml | grep -i content-type      # application/xml
curl -sI -A Googlebot https://kudos.dcerdan.es/ | grep -iE 'HTTP|cache-control'   # 200 y s-maxage=600
curl -sI 'https://kudos.dcerdan.es/api/share-image?type=profile&username=<usuario con el ADN visible>' | grep -iE 'HTTP|content-type|cache-control'   # 200, image/png y s-maxage=60
curl -s https://kudos.dcerdan.es/ | grep -c '<h1>Kudos</h1>'               # navegador: 0, recibe la SPA vacía
```

Alta en los buscadores (la hace el humano, una vez):
1. Da de alta `kudos.dcerdan.es` en Google Search Console como propiedad de dominio, con un registro TXT en OVH.
2. Envía `https://kudos.dcerdan.es/sitemap.xml`.
3. Pide la indexación de la portada.
4. Haz lo mismo en Bing Webmaster Tools, si quieres.
5. Enlaza Kudos desde dcerdan.es y desde el README del repositorio.

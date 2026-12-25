# Producción

**Los agentes no ejecutan nada en producción (R10).** Preparan los cambios en el repositorio y redactan *runbooks* que ejecuta el humano. Aquí está cómo es; cómo se monta, en [puesta-en-marcha.md](puesta-en-marcha.md), y cómo se mantiene, en [operacion.md](operacion.md).

## 1. Infraestructura

- VPS (OVH) de 4 GB compartido; Kudos dispone de ~2–2,5 GB, 2 vCores y 40 GB de disco.
- Frontend en Vercel (`kudos.dcerdan.es`); API en el VPS (`api.kudos.dcerdan.es`).
- `Backend/compose.prod.yml` (proyecto `kudos`; ancla `x-laravel: &laravel` compartida por `app`, `worker` y `scheduler`):

| Servicio | Función | Memoria |
|---|---|---|
| `nginx` | Servidor web interno | 64M |
| `app` | PHP-FPM (`memory_limit` 512M, hasta 5 procesos) | 1G |
| `worker` | `queue:work --queue=default,catalog` (cola en la **base de datos**: `QUEUE_CONNECTION=database`; `memory_limit` 384M) | 512M |
| `scheduler` | `schedule:work` (solo encola) | 128M |
| `postgres` | Base de datos | 512M |
| `redis` | Caché (las sesiones van a la base de datos, `SESSION_DRIVER`); `maxmemory 64mb`, `allkeys-lru` | 128M |

Cada servicio tiene `memswap_limit` igual a su límite de memoria, así que no puede usar *swap* aunque el VPS la tenga (dentro del contenedor, `memory.swap.max` vale 0). Sin él, Docker le dejaría usar además otro tanto de *swap*, y el presupuesto de 2,3 GB podría llegar a 4,6 GB entre memoria y *swap*. Así, un servicio que se pasa falla rápido y deja rastro (`docker events --filter event=oom`) en vez de volver lento todo el VPS. Si se cambia un límite, `memswap_limit` cambia con él. Los límites son techos, no reservas: en reposo, los seis suman unos 170 MB.

- **Redis con LRU:** al llenarse los 64 MB de `maxmemory`, Redis expulsa cualquier clave. Casi todo es caché que se puede volver a calcular (Wikidata y Wikipedia, 7 días; las listas de similares, unos 3,1 KB cada una durante 24 h, `discovery.similar.cache_hours`), pero también están ahí los contadores de los limitadores: si se expulsa uno, ese usuario recupera sus intentos antes de tiempo. El peligro son los similares: si un rastreador recorriera las 26.000 fichas en 24 horas, ocuparían unos 82 MB. El contenedor tiene 128M, el doble de `maxmemory`, porque la copia RDB (`--save 60 1`) hace un *fork* que puede llegar a duplicar la memoria y los búferes de los clientes van por encima de `maxmemory`.

  **Margen medido en el VPS** (14-12-2026, con la versión desplegada entonces): 6,4 MB en uso, un pico de 8,1 MB, `evicted_keys` a 0, la última copia RDB correcta y 1,4 MB de copia en escritura (`rdb_last_cow_size`). Hay margen de sobra y no se cambia nada. Los cambios posteriores (recomendaciones agrupadas, similares en frío) usan las mismas claves con el mismo tamaño y las mismas horas. Conviene repetir la medida ([operacion.md](operacion.md) §1, «Lo que crece») cuando crezcan el tráfico o el catálogo. Si `evicted_keys` pasa de 0, o el pico más `rdb_last_cow_size` se acerca a 128 MB, se sube el contenedor a 192M (y `memswap_limit` con él) o se bajan las horas de la caché de similares.
- **Compresión gzip:** la hace el Nginx interno (`Backend/docker/prod/nginx.conf`) para `application/json` y los demás tipos de texto (`text/html` siempre), con nivel 5, `gzip_proxied any` y `Vary: Accept-Encoding`. Las imágenes no se comprimen: son WebP. El JSON pesa unas 6 veces menos (`GET /home`, de 79,5 a 12,9 kB). El mínimo de 1 kB (`gzip_min_length`) solo se aplica a los ficheros de `public/`: las respuestas de PHP llegan sin `Content-Length` y se comprimen todas. El Nginx del host no necesita cambios: con `proxy_http_version 1.1` reenvía `Accept-Encoding` al interno y deja pasar la respuesta ya comprimida sin volver a comprimirla (comprobado en local con un proxy delante). Para comprobarlo:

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
  - `command: ["php", "-d", "memory_limit=384M", "artisan", "queue:work", "--queue=default,catalog", "--tries=3", "--backoff=60", "--max-time=3600"]`. `default` (avisos de estreno de la wishlist e importación de valoraciones) tiene prioridad sobre `catalog` (importaciones, imágenes del catálogo y recálculos). Los avatares y las imágenes de las propuestas no pasan por la cola: se procesan en `app` durante la petición (`dispatchSync`);
  - los jobs del catálogo declaran `$tries`, `$backoff` y `$timeout` (120 s; 170 s el que recorre los listados), que prevalecen sobre las opciones del comando; `retry_after` de la cola es 180;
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
| `KUDOS_AUTH_PER_MINUTE` | Peticiones por IP y minuto del limitador `auth`, compartido por `register`, `login` y `recover` (se lee en `config/kudos.php`); vacía = 6. Cuenta también los logins correctos: si muchos usuarios entran a la vez desde la misma IP (un aula, una presentación), súbela en `.env.production` y recrea el servicio `app` con `kudos-dc up -d app` (la función de [operacion.md](operacion.md) §1, que mantiene la versión desplegada), sin desplegar código: el *entrypoint* regenera la caché de configuración al arrancar. Vacía, no entera o menor que 1 = 6 |
| `KUDOS_REGISTRATIONS_PER_DAY` | Cuentas nuevas por IP y día (se lee en `config/kudos.php`). Solo cuentan los registros completados. Vacía, no entera o menor que 1 = 20. Se sube igual que `KUDOS_AUTH_PER_MINUTE` si muchas personas se registran desde la misma IP |
| `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET` | Twitch/IGDB (proveedor de videojuegos). La Steam Store API no lleva clave |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | Claves con las que se firman los avisos *push* (se leen en `config/kudos.php`). Hacen falta las dos; si falta una, no se ofrecen y todo lo demás funciona igual. Se generan una vez con el comando de abajo y se aplican recreando `app`, `worker` y `scheduler`. **Cambiarlas deja sin avisos a los dispositivos ya dados de alta**, hasta que cada persona los active de nuevo. El contacto que recibe el servicio *push* es la dirección del sitio (`FRONTEND_URL`) |
| `KUDOS_TAG` | Etiqueta de las imágenes de GHCR (`kudos-api` y `kudos-web`) que usa `compose.prod.yml`: el SHA corto del commit o `main` (por defecto). La fijan `deploy.sh` y la función `kudos-dc`; **no va en los `.env`** ni en sus plantillas ([operacion.md](operacion.md) §2) |
| `SESSION_DRIVER` | `database`: las sesiones van a la tabla `sessions`, que tiene índice en `user_id` y permite listar y cerrar las de un usuario (con Redis no se pueden buscar por usuario). Se lee en `config/session.php`, como las tres siguientes. La SPA pide `/sanctum/csrf-cookie` al cargar, que pasa por el *middleware* `web` y abre una sesión anónima (una fila sin `user_id`) por navegador; se reutiliza mientras no caduque (`SESSION_LIFETIME`) y las caducadas las borra la lotería de `config/session.php` (2 de cada 100 peticiones). El login la regenera y la deja a nombre del usuario (`user_id`), y cerrar todas las sesiones de un usuario borra sus filas |
| `SESSION_DOMAIN` | `.kudos.dcerdan.es`: la cookie de sesión y la `XSRF-TOKEN` valen para la API y el frontend, y el frontend puede leer la segunda. **Nunca `.dcerdan.es`**: se compartirían con cualquier otra web bajo ese dominio. En local, `null` |
| `SESSION_SECURE_COOKIE` | `true`: la cookie solo viaja por HTTPS (el *proxy* ya es de confianza, `trustProxies`). En local, `false` |
| `SANCTUM_STATEFUL_DOMAINS` | Hosts del frontend, separados por comas y sin esquema, cuyas peticiones autenticará Sanctum con la cookie de sesión (se lee en `config/sanctum.php`). En producción, `kudos.dcerdan.es`; en local hace falta el puerto (`localhost:5174`, …), porque el valor por defecto lo omite |
| `SKIP_BACKUP`, `HEALTH_URL`, `HEALTH_RETRIES`, `HEALTH_DELAY` | Variables opcionales de `deploy.sh` (por defecto: sin definir, `http://127.0.0.1:8001/up`, 24 y 5 s). `SKIP_BACKUP=1` omite la copia previa y es solo para el primer despliegue; las otras tres ajustan la comprobación de `/up`. Son del script: **no van en los `.env`** ni en sus plantillas ([operacion.md](operacion.md) §2) |

Para generar las claves VAPID, desde `Backend/` en local. Es la única vez que se ven: van directas a `.env.production`, sin pasar por el repo.

```bash
./vendor/bin/sail php -r 'require "vendor/autoload.php"; print_r(Minishlink\WebPush\VAPID::createVapidKeys());'
```

**Sobran en el servidor.** Desde que la aplicación no envía correos, nada lee `AUTH_EMAIL_VERIFICATION`, las `MAIL_*` ni las `AUTH_PASSWORD_*`. Se pueden borrar de `.env.production` en cualquier momento.

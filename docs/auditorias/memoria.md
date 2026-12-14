# Auditoría de memoria y crecimiento en producción

Revisión de lo que crece con el tiempo y de los límites de memoria de `Backend/compose.prod.yml`, hecha el 11 de diciembre de 2026 sobre `main` (`28242b9`). No cambia código: de aquí salen las issues de la etapa 2 (§8).

- **Solo código, configuración y mediciones en local** (§2). Nada se ha ejecutado contra el VPS ni contra producción (R10). Lo que depende del servidor real queda en §6 con el comando que tiene que ejecutar el humano.
- **Relación con las otras auditorías:** [backend.md](backend.md) dejó fuera esta revisión de forma explícita, y [rendimiento.md](rendimiento.md) midió las consultas sobre la misma base `kudos_perf`. Aquí no se repiten sus hallazgos: se citan cuando hace falta.
- **Fuera de alcance:** conectarse al VPS, cambiar producción y aplicar los arreglos (etapa 2).

## Índice

1. [Resumen](#1-resumen)
2. [Cómo se ha medido](#2-cómo-se-ha-medido)
3. [Inventario de lo que crece](#3-inventario-de-lo-que-crece)
4. [Memoria de `compose.prod.yml`](#4-memoria-de-composeprodyml)
5. [Vigilancia barata](#5-vigilancia-barata)
6. [Comprobaciones para el humano](#6-comprobaciones-para-el-humano)
7. [Lo que ya está bien](#7-lo-que-ya-está-bien)
8. [Issues propuestas para la etapa 2](#8-issues-propuestas-para-la-etapa-2)

Las rutas son relativas a la raíz del repositorio. Las de `vendor/` son las de `Backend/vendor/` (Laravel 12.74.0 e intervention/image 3.11.8, las de `composer.lock`).

**Escala de esfuerzo:** S, menos de medio día; M, uno o dos días; L, más de dos días o con riesgo de romper producción.

## 1. Resumen

- **El riesgo de memoria real no está en el *worker*, sino en PHP-FPM.** Los avatares y las imágenes de las propuestas se procesan durante la petición (`dispatchSync` en `Backend/app/Actions/UpdateProfileAction.php:50` y `Backend/app/Actions/CreateProposalAction.php:41`), no en la cola. El límite de subida es de 5 MB de **fichero**, no de píxeles: un PNG plano de 0,19 MB y 8000 × 8000 px agota los 512 MB de `memory_limit`. Medido: con el contenedor a 512 MB, el sistema lo mata (`OOMKilled=true`); sin límite de contenedor, PHP aborta con *Allowed memory size exhausted*. Ni `PUT /profile` ni `POST /proposals` tienen límite de peticiones (M1).
- **El procesado de imágenes duplica la imagen entera para sacar el color dominante.** Sin esa copia, el pico baja de 145 a 64 MB en una foto de 12 MP (M2).
- **El *worker* sí puede morir sin dejar rastro, pero hoy es poco probable.** `memory_limit` y el límite del contenedor valen lo mismo (512 MB), y con una imagen de 64 MP el sistema mata el proceso antes de que PHP llegue a escribir el error en el log (medido). Con `memory_limit` a 384M, en cambio, PHP aborta antes y deja el error. Solo procesa imágenes del catálogo, que los proveedores sirven a tamaños acotados (1920 × 1080 o 1280 px de ancho; 54 MB de pico medido con 1920 × 1080) (M3).
- **`notifications` y `failed_jobs` crecen sin límite.** No hay `queue:prune-failed` ni modelos `Prunable`. Cada notificación ocupa 879 B con sus índices (medido); con 1.000 al día son unos 320 MB al año. El aviso de estrenos de la wishlist usa esa tabla para no repetir avisos, así que la purga tiene que respetar su ventana (C1, C2).
- **PostgreSQL y el *scheduler* caben con margen.** PostgreSQL con los parámetros de producción y 28 conexiones simultáneas sobre `kudos_perf` llega a 329 MB de 512 MB, incluido un `REINDEX` de las tres tablas grandes. Tres procesos de Laravel a la vez en el *scheduler* ocupan 77 MB de 128 MB.
- **Redis puede llenarse con la caché de similares.** Cada lista ocupa unos 3,1 KB (medido); si se visitan los 26.000 ítems en 24 horas, serían 82 MB frente a los 64 MB de `maxmemory`. Con `allkeys-lru` se expulsan claves, y entre ellas pueden caer los contadores diarios de votos (M4).
- **Sin `memswap_limit`, cada contenedor puede usar tanto *swap* como memoria** si el VPS tiene *swap*: el presupuesto de 2,3 GB podría llegar a 4,6 GB entre memoria y *swap* (M5).
- **El disco aguanta.** Al tope previsto de 26.000 ítems, las imágenes del catálogo ocuparán unos 5 GB, la base de datos unos 250 MB y sus volcados unos 28 MB cada uno, sobre 40 GB de disco. Las imágenes del catálogo crecen unos 170 MB al día mientras dura la importación.
- **Vigilancia propuesta:** un aviso de caída desde GitHub Actions y un script de cron en el VPS para el disco, la memoria y los contenedores matados. Ninguno de los dos ocupa memoria en el VPS. Laravel Pulse no compensa por ahora: necesita un proceso más, escribe en la base de datos en cada petición y su panel exige sesión web, que la API no tiene (§5).

## 2. Cómo se ha medido

Todo en local, sobre la base `kudos_perf` (copia de la de desarrollo ampliada a 26.000 ítems, 5.055 usuarios, 224.280 votos, 20.001 comentarios y 1.004 listas; su construcción está en [rendimiento.md](rendimiento.md) §2). `kudos_perf` no se ha modificado: las pruebas de escritura usan tablas temporales o una copia aparte.

| Qué | Cómo |
|---|---|
| **Tamaño por fila** | `pg_total_relation_size()` (tabla, índices y TOAST) dividido entre `count(*)` en `kudos_perf`. `notifications` está vacía en `kudos_perf`: se han insertado 100.000 notificaciones `comment_replied` realistas (627 caracteres de `data` de media) en una tabla temporal `CREATE TEMP TABLE … (LIKE notifications INCLUDING ALL)`, que desaparece al cerrar la sesión |
| **Volcados** | `pg_dump -Fc` dentro del contenedor `backend-pgsql-1`, contando los bytes: 29.631.411 B (28,3 MiB) para `kudos_perf`, que ocupa 257 MB |
| **Imágenes en disco** | Tamaño medio de las variantes WebP de `Backend/storage/app/public/items/` en las cuatro categorías actuales (2.192 pares `thumb` + `banner`) y número medio de imágenes por ítem en `kudos_db` |
| **Memoria del procesado de imágenes** | La imagen de producción `kudos-api:latest` que hay en local (PHP 8.4.26, GD *bundled*, intervention/image 3.11.8 y `memory_limit` 512M también en la CLI) con `docker run -m 512m --memory-swap 512m`, como el *worker* sin *swap*. Un script reproduce `MediaManager::processItemVariants()` (400 y 1280 px) con los mismos pasos de `InterventionImageProcessor::convertToWebp()` y anota `memory_get_peak_usage(true)` (la memoria que Zend ha pedido al sistema) y `VmHWM` (el pico de RSS del proceso). La imagen local es de hace dos meses: el `Dockerfile` actual fija PHP 8.5.12, pero GD se compila igual (`docker-php-ext-install gd`) |
| **Procesos de Laravel** | La misma imagen: RSS de un proceso con el *kernel* de consola arrancado, y tres procesos anidados con `-m 128m` (como `schedule:work` → `schedule:run` → tarea) leyendo `memory.current` del *cgroup* |
| **Peticiones y tareas** | En Sail contra `kudos_perf`: pico de memoria de Zend de cinco endpoints pasados por el *kernel* HTTP y de las tareas programadas con `QUEUE_CONNECTION=null` (encolan en vacío) |
| **PostgreSQL** | Un contenedor desechable `postgres:18-alpine` con los mismos parámetros que `compose.prod.yml` y `-m 512m`, con `kudos_perf` restaurada (198 MB tras restaurar). `pgbench` con cuatro consultas reales (el listado de películas de [rendimiento.md](rendimiento.md) Q1, la de `kudos:audit-consistency`, una agregación de votos por ítem y un filtro por géneros) y un muestreo cada 0,5 s de `anon + shmem` en `memory.stat`. La caché de páginas (`file`) no cuenta: llena el *cgroup* pero el núcleo la libera antes de matar nada |
| **Redis** | 300 listas de similares calculadas con `SimilarItemsService::similarIds()` sobre `kudos_perf`, con un prefijo de caché propio, y la suma de `MEMORY USAGE` de esas claves (borradas después) |
| **Documentación** | Para Docker, Redis, GitHub Actions y Pulse, la documentación oficial de sus repositorios (`docker/docs`, `docker/cli`, `redis/docs`, `github/docs` y la rama `12.x` de `laravel/docs`). Lo de Docker Compose se ha comprobado además en local (Compose 5.6.1) |

## 3. Inventario de lo que crece

### 3.1 Tabla

| Qué crece | Dónde | Coste medido | Ritmo | Límite o limpieza | Hallazgo |
|---|---|---|---|---|---|
| `notifications` | PostgreSQL | 879 B por fila | Una por respuesta a un comentario, *like* a una lista, estreno de la wishlist y contenido retirado | Ninguna. Solo se borran al borrar la cuenta (`Backend/app/Actions/DeleteAccountAction.php:55`) | C1 |
| `failed_jobs` | PostgreSQL | El *payload* y la traza entera de la excepción (`vendor/laravel/framework/src/Illuminate/Queue/Failed/DatabaseUuidFailedJobProvider.php:62`) | Solo con fallos, pero un proveedor caído puede hacer fallar los ~1.000 refrescos diarios del catálogo | Ninguna: `queue:prune-failed` no está programado (`Backend/routes/console.php`) | C2 |
| `votes` y `kudos_transactions` | PostgreSQL | 224 + 487 = 711 B por voto (en `kudos_perf`, 190.853 de los 190.863 movimientos son `vote_first_time_item`) | Con la actividad: 1.000 votos al día son unos 260 MB al año | Ninguna, a propósito: `kudos_transactions` es el libro de movimientos | — |
| `items` | PostgreSQL | 3.798 B por ítem | ~900 al día hasta agotar los listados ([pipeline-catalogo.md](../integraciones/pipeline-catalogo.md) §5); tope previsto, unos 26.000 (≈ 99 MB) | `catalog:purge-stale` vacía los datos de TMDB, no borra filas | — |
| `users` y `profiles`, `item_comments`, `list_items` | PostgreSQL | 982, 362 y 236 B por fila | Con la actividad | Ninguna, a propósito | — |
| Filas borradas con *soft delete* | PostgreSQL | El mismo que la fila viva | Con la moderación | Nunca se purgan: `SoftDeletes` en `Backend/app/Models/Item.php:23`, `Backend/app/Models/ItemComment.php:21`, `Backend/app/Models/UserList.php:22` y `Backend/app/Models/Proposal.php:19` | C3 |
| `personal_access_tokens` | PostgreSQL | — | Uno por inicio de sesión | `sanctum:prune-expired --hours=24` a diario (`Backend/routes/console.php:93`) | — |
| `jobs` | PostgreSQL | — | Las filas se borran al terminar cada job | — | — |
| WAL (`pg_wal`) | Volumen `pgdata` | 448 MB en local tras cargar `kudos_perf` | Con las escrituras | `max_wal_size` es 1 GB por defecto y no se cambia en `compose.prod.yml`; es un límite orientativo, no estricto | — |
| Imágenes del catálogo | Volumen `storage-public` | 187 KB por película, 176 por serie, 200 por videojuego y 286 por destino (tabla de §3.2) | ~170 MB al día durante la importación; unos 5 GB con 26.000 ítems | Las variantes que dejan de usarse se borran al refrescar (`Backend/app/Jobs/Catalog/DownloadItemImagesJob.php:152`) y las de TMDB, a los 180 días sin refresco (`Backend/app/Jobs/Catalog/PurgeStaleCatalogItemsJob.php:15-19`). No se copian: se vuelven a descargar | — |
| Avatares anteriores | `storage-public/avatars/` | Un WebP de 256 px por cambio | Cada cambio de avatar | El anterior no se borra nunca (`Backend/app/Jobs/ProcessUserAvatarJob.php:69-77` solo guarda la ruta nueva) | C4 |
| Imágenes de propuestas rechazadas | `storage-public/proposals/` | Dos variantes por imagen | Cada propuesta rechazada | Solo se mueven al aceptar (`Backend/app/Actions/ReviewProposalAction.php:59` y `:118`); las rechazadas se quedan | C4 |
| Temporales de subidas | Capa del contenedor `app` (`storage/app/private/temp_uploads`, no es un volumen) | Hasta 5 MB por subida fallida | Solo si PHP muere a mitad (M1): el `finally` que los borra no llega a ejecutarse | Desaparecen al recrear el contenedor, en cada despliegue | M1 |
| Volcados de la base de datos | `~/backups/kudos` en el VPS | 28,3 MiB por volcado con el volumen de `kudos_perf` | Uno al día (cron) y uno por despliegue | 7 días (`deploy/backup-db.sh:12` y `:33`) | — |
| Copias de imágenes | `~/backups/kudos` | Solo lo que suben las personas | Una al día | 7 días (`deploy/backup-storage.sh:22` y `:97`). Las imágenes del catálogo no entran salvo con `STORAGE_SCOPE=all`, que `deploy/README.md` §8 reserva para copias puntuales | — |
| Logs de Docker | `/var/lib/docker/containers` | — | — | 3 ficheros de 10 MB por servicio (`Backend/compose.prod.yml:22-26`): 180 MB como mucho entre los seis | — |
| Log de moderación | Volumen `storage-logs` | Una línea por acción | Con la moderación | Diario, 30 ficheros (`Backend/config/logging.php:129-135`). El canal `security` (`:137-143`) no lo usa ningún código | — |
| Imágenes de Docker | `/var/lib/docker` | `kudos-api:latest` local: 249 MB | Una por despliegue | `deploy.sh` borra las etiquetas que no son la desplegada, la anterior ni `main` ([produccion.md](../infra/produccion.md) §6). Las capas huérfanas y la caché de construcción, a comprobar (§6) | — |
| Caché de Redis | Memoria y volumen `redisdata` | 3,1 KB por lista de similares | Con las visitas a las fichas | `maxmemory 64mb` con `allkeys-lru` (`Backend/compose.prod.yml:155`). Todas las claves caducan salvo la marca de la wishlist (`Backend/app/Console/Commands/NotifyWishlistReleasesCommand.php:55`, una sola clave) | M4 |

### 3.2 Imágenes del catálogo al tope previsto

| Categoría | `thumb` + `banner` de media | Imágenes por ítem (`kudos_db`) | Por ítem | Ítems previstos | Total |
|---|---|---|---|---|---|
| Películas | 32.348 + 61.292 B | 2,00 | 187 KB | 12.000 | 2,25 GB |
| Series | 32.130 + 55.775 B | 2,00 | 176 KB | 7.000 | 1,23 GB |
| Videojuegos | 18.312 + 82.749 B | 1,98 | 200 KB | 5.000 | 1,00 GB |
| Destinos | 25.648 + 260.424 B | 1,00 | 286 KB | 2.000 | 0,57 GB |
| **Total** | | | | **26.000** | **5,05 GB** |

El reparto de los 26.000 ítems es el de `kudos_perf`. El número de imágenes por ítem sale de una muestra pequeña (125 ítems en `kudos_db`). [produccion.md](../infra/produccion.md) §4 ya habla de 2,3 GB, así que producción estaría a mitad de camino. Al ritmo de importación (~600 de TMDB y ~300 videojuegos al día), son unos 170 MB al día hasta el tope.

### 3.3 Hallazgos

| ID | Dónde | Problema | Propuesta | Esfuerzo |
|---|---|---|---|---|
| C1 | `Backend/app/Notifications/InAppNotification.php:19-22` (canal `database`), sin purga | `notifications` crece sin límite: 879 B por notificación, unos 320 MB al año con 1.000 al día. Además, `Backend/app/Jobs/NotifyWishlistReleasesJob.php:52-58` decide si ya avisó buscando en esa tabla (`whereDoesntHave` sobre `data::jsonb ->> 'item_id'`): cuanto más crece, más le cuesta, y borrar avisos recientes haría que se repitieran | Una purga programada (`MassPrunable` en un modelo de notificaciones o un comando con `DELETE` directo) que borre las leídas a partir de cierta antigüedad. La retención mínima tiene que superar la ventana de la wishlist (`kudos.wishlist.release_lookback_days`, 7 días por defecto). **La antigüedad la decide el humano**: `ContentRemovedNotification` es la exposición de motivos de la DSA ([cumplimiento.md](../legal/cumplimiento.md) §3, punto 3) y la política de privacidad tiene un apartado de conservación | S |
| C2 | `Backend/routes/console.php` (no programa `queue:prune-failed`) | Los jobs fallidos se acumulan con su traza entera | `Schedule::command('queue:prune-failed --hours=720')` a diario (el comando y su opción `--hours`, en `vendor/laravel/framework/src/Illuminate/Queue/Console/PruneFailedJobsCommand.php:18-19`). 30 días dejan margen para revisarlos | S |
| C3 | Modelos con `SoftDeletes` (§3.1) | Lo borrado se queda para siempre | No se propone purgarlo todavía: hoy es poco volumen y un ítem o comentario borrado puede ser la prueba de una decisión de moderación. Revisarlo cuando haya cifras de producción (§6) | — |
| C4 | `Backend/app/Jobs/ProcessUserAvatarJob.php:69-77`, `Backend/app/Actions/ReviewProposalAction.php:59` | Los avatares sustituidos y las imágenes de las propuestas rechazadas no se borran, y además entran en la copia diaria de imágenes (`avatars/` y `proposals/` se copian enteras, `deploy/backup-storage.sh:28`) | Borrar el avatar anterior después de guardar el nuevo, y las imágenes de la propuesta al rechazarla (o en una purga programada) | S |

## 4. Memoria de `compose.prod.yml`

### 4.1 Presupuesto frente a lo medido

El presupuesto está en la cabecera (`Backend/compose.prod.yml:11-14`): 2,3 GB entre los seis servicios, sobre un VPS de 4 GB compartido.

| Servicio | Límite | Qué lo llena | Medido | Margen |
|---|---|---|---|---|
| `app` (PHP-FPM) | 1G (`:52-56`) | Hasta 5 procesos (`Backend/docker/prod/php-fpm.conf:6-10`), cada uno con `memory_limit` 512M (`Backend/docker/prod/php.ini:9`), y la OPcache compartida de 128 MB como mucho (`php.ini:19`) | Peticiones de lectura: 24-34 MB de pico de Zend (incluidos los ~22 MB del arranque). Una foto de 12 MP: 145 MB de Zend y 123 MB de RSS. Una imagen de 64 MP: supera `memory_limit` | Bien con peticiones normales; una sola imagen enorme llega a los 512 MB de `memory_limit`, la mitad del contenedor, y dos a la vez lo superarían (cuenta, no medido con FPM) (M1) |
| `worker` | 512M (`:66-70`) | Un proceso de `queue:work` con `memory_limit` 512M | Laravel arrancado: 43 MB de RSS (20 MB de Zend). Imagen del catálogo de 1920 × 1080: 54 MB de RSS | Holgado con las imágenes del catálogo; sin margen con una imagen grande (M3) |
| `scheduler` | 128M (`:80-83`) | `schedule:work` lanza `schedule:run` cada minuto, y este lanza cada tarea como otro proceso de Artisan (`vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleWorkCommand.php:61` y `vendor/laravel/framework/src/Illuminate/Console/Scheduling/Event.php:212`) | Tres procesos de Laravel a la vez: 77 MB en el *cgroup*. Las tareas de `routes/console.php`, solo encolando: 22-24 MB de Zend | Unos 50 MB |
| `postgres` | 512M (`:144-147`) | `shared_buffers` 128MB, `work_mem` 4MB, `maintenance_work_mem` 64MB, `max_connections` 30 (`:121-134`) | 191 MB con 8 clientes, 287 MB con 28 y 329 MB con 28 más `REINDEX` de `items`, `votes` y `kudos_transactions` y `VACUUM ANALYZE`. Ningún `oom_kill` | Unos 180 MB en el peor caso probado |
| `redis` | 128M (`:163-166`) | `maxmemory 64mb` y la copia RDB cada 60 s si hay cambios (`:155`) | Local casi vacío; 3,1 KB por lista de similares | Justo en el peor caso de la documentación (M4) |
| `nginx` | 64M (`:106-109`) | Sirve estáticos y pasa a PHP | No medido (sin cambios respecto al despliegue actual) | — |

### 4.2 Imágenes: cuánto cuesta cada tamaño

| Imagen de prueba | Fichero | ¿Pasa el límite de 5 MB? | Pico de Zend | Pico de RSS | Con 512 MB de contenedor |
|---|---|---|---|---|---|
| JPEG 1920 × 1080 (2 MP, como las del catálogo) | 0,76 MB | Sí | 29 MB | 54 MB | Bien |
| JPEG 4000 × 3000 (12 MP) | 4,72 MB | Sí | 145 MB | 123 MB | Bien (igual como avatar, recortado a 256 px) |
| JPEG 6000 × 4000 (24 MP) | 9,45 MB | No | 285 MB | 218 MB | Bien |
| PNG plano 6000 × 6000 (36 MP) | 0,11 MB | Sí | 425 MB | 312 MB | Bien |
| PNG plano 7000 × 6000 (42 MP) | 0,13 MB | Sí | 494 MB | 358 MB | Bien, al borde de `memory_limit` |
| PNG plano 8000 × 8000 (64 MP) | 0,19 MB | Sí | — | — | Muerto por el sistema (salida 137, `OOMKilled=true`). Sin límite de contenedor: *Allowed memory size of 536870912 bytes exhausted* en `vendor/intervention/image/src/Drivers/Gd/Cloner.php:61` |
| PNG plano 12000 × 12000 (144 MP) | 0,43 MB | Sí | — | — | Muerto por el sistema. Sin límite de contenedor: el mismo error en `vendor/intervention/image/src/Drivers/Gd/Decoders/FilePathImageDecoder.php:37` |

Sin la copia del color dominante (M2), el pico de Zend baja de 145 a 64 MB con 12 MP y de 285 a 110 MB con 24 MP, y el de RSS, de 123 a 101 MB y de 218 a 130 MB.

### 4.3 Hallazgos

| ID | Dónde | Problema | Propuesta | Esfuerzo |
|---|---|---|---|---|
| M1 | `Backend/app/Actions/UpdateProfileAction.php:50`, `Backend/app/Actions/CreateProposalAction.php:41`, `Backend/app/Rules/FileOrUrlRule.php:28-35`, `Backend/app/Services/Media/RemoteImageDownloader.php:39` | Los avatares y las imágenes de las propuestas se procesan **en PHP-FPM**, durante la petición. Solo se comprueban el tamaño del fichero (5 MB, `Backend/config/media.php:4`) y el tipo; nunca las dimensiones. Un PNG de 0,19 MB de 64 MP agota `memory_limit` (§4.2): la petición acaba en 500 y el temporal se queda en el disco del contenedor, porque PHP no ejecuta el `finally` tras un error fatal (comprobado en la imagen de producción: sí ejecuta las funciones de cierre, pero no el `finally`). Dos subidas así a la vez superarían el 1G de `app` (2 × 512 MB más la OPcache; es una cuenta, no se ha medido con FPM), y el sistema mataría algún proceso del contenedor. Ni `PUT /profile` (`Backend/routes/api.php:80`) ni `POST /proposals` (`:122`) tienen *throttle*, y `bootstrap/app.php` no activa `throttleApi()` | Rechazar por píxeles antes de decodificar: `getimagesize()` lee solo la cabecera (es lo que usa la regla `dimensions` de Laravel). En las subidas, en `FileOrUrlRule`; en las URL, en `RemoteImageDownloader` después de descargar. Un tope de unos 25 MP deja pasar una foto de 24 MP y queda lejos de los 42 MP medidos. Añadir un *throttle* con nombre a las dos rutas | S |
| M2 | `Backend/app/Services/Media/InterventionImageProcessor.php:114-116` | Para el color dominante se clona la imagen entera a tamaño original: Intervention copia el mapa de bits completo (`vendor/intervention/image/src/Drivers/Gd/Frame.php:189-192`, `Cloner::clone`). Duplica el pico | Sacar el color después de `scaleDown()`/`cover()` (línea 49-55), sobre la imagen ya reducida, o de una copia reducida. El resultado de `resize(1, 1)` es prácticamente el mismo | S |
| M3 | `Backend/compose.prod.yml:63` y `:66-70` | El *worker* tiene el mismo límite que `memory_limit` (512 MB). Medido con la imagen de 64 MP en un contenedor de 512 MB: el sistema mata el proceso (`OOMKilled=true`) antes de que PHP aborte, así que no queda nada en el log; Docker lo reinicia (`restart: unless-stopped`). El job se queda reservado hasta `retry_after` (180 s, `Backend/config/queue.php:44`) y cada reserva suma un intento (`vendor/laravel/framework/src/Illuminate/Queue/DatabaseQueue.php:420-424`): a los 3 pasa a `failed_jobs`. `--memory` no está puesto, así que vale 128 (`vendor/laravel/framework/src/Illuminate/Queue/Console/WorkCommand.php:46`): Laravel lo comprueba entre job y job (`vendor/laravel/framework/src/Illuminate/Queue/Worker.php:363` y `:850-853`) y tras un job de imagen Zend vuelve a 10-14 MB (medido), así que solo salta con una fuga. `--max-jobs` vale 0, sin límite (`WorkCommand.php:43`), pero `--max-time=3600` ya recicla el proceso cada hora | Bajar `memory_limit` solo en el *worker* (`php -d memory_limit=384M artisan queue:work …`) para que sea PHP quien falle y lo deje en el log. Medido con 384M en el mismo contenedor de 512 MB: las imágenes de 64 y 144 MP terminan en *Allowed memory size of 402653184 bytes exhausted*, sin `OOMKilled`. `--memory` y `--max-jobs` pueden quedarse como están. Si algún día el *worker* procesa imágenes de usuarios, aplicar M1 antes | S |
| M4 | `Backend/compose.prod.yml:155` y `:163-166` | Con `allkeys-lru`, Redis expulsa cualquier clave al llenarse. Las listas de similares (3,1 KB cada una, 24 h, `Backend/config/discovery.php:45`) pueden llegar a 82 MB si un rastreador recorre las 26.000 fichas. Entre las claves que se pueden expulsar están los contadores diarios de votos (`Backend/app/Services/KudosService.php:233-236`): si cae uno, ese usuario vuelve a cobrar recompensa completa ese día, aunque al ser LRU es raro que caiga el de alguien que está votando. Además, la documentación de Redis avisa de que una copia RDB puede usar hasta el doble de memoria ([administración de Redis](https://redis.io/docs/latest/operate/oss_and_stack/management/admin/)) y recomienda dejar margen para los búferes por encima de `maxmemory` ([expulsión de claves](https://redis.io/docs/latest/develop/reference/eviction/)): 2 × 64 MB es justo el límite de 128M | Medir primero en producción (`evicted_keys`, `used_memory_peak` y `rdb_last_cow_size`, §6). Si hay expulsiones, subir el contenedor a 192M o bajar las horas de la caché de similares | S (evaluación) |
| M5 | Todos los servicios de `compose.prod.yml` | Sin `memswap_limit`, Docker deja a cada contenedor usar tanto *swap* como su límite de memoria si el VPS tiene *swap* ([documentación de Docker](https://docs.docker.com/engine/containers/resource_constraints/#--memory-swap-details)). Comprobado con Compose 5.6.1: sin `memswap_limit`, `memory.swap.max` vale 512 MB; con `memswap_limit: 512m`, vale 0. Bajo presión, el VPS se volvería lento en vez de matar el contenedor que se pasa | El humano comprueba si hay *swap* (§6) y decide: `memswap_limit` igual al límite en cada servicio (falla rápido y se ve) o dejarlo así (aguanta picos a costa de velocidad) | S |
| M6 | `Backend/compose.prod.yml:58-59` | El comentario dice que la cola `default` lleva los avatares, y ya no es así (M1). [produccion.md](../infra/produccion.md) §2, `deploy/README.md` y [arquitectura.md](../backend/arquitectura.md) decían lo mismo y se han corregido en este cambio (R1) | Corregir el comentario cuando se toque el fichero por M3 o M5 | S |

**Estado de M4:** evaluado con la comprobación 6 de §6, que el humano ejecutó en el VPS el 14-12-2026: 6,4 MB en uso, un pico de 8,1 MB frente a los 64 MB de `maxmemory`, `evicted_keys` a 0 y 1,4 MB de copia en escritura en la última copia RDB, que terminó bien. Hay margen y no se cambia ni el contenedor ni la caché de similares; cuándo revisarlo y qué hacer entonces está en [produccion.md](../infra/produccion.md) §1.

**PostgreSQL** no necesita cambios: en el peor caso probado le sobran unos 180 MB, y la cuenta teórica también cabe. `effective_cache_size` solo orienta al planificador y no reserva memoria (lo dice su descripción en `pg_settings`). Con los valores por defecto de PostgreSQL 18 (`autovacuum_max_workers` 3 y `autovacuum_work_mem` -1, que hereda los 64 MB de `maintenance_work_mem`), tres *autovacuum* a la vez podrían sumar 192 MB a los 128 MB de `shared_buffers`. Las conexiones reales son unas diez (5 de FPM, el *worker*, el *scheduler* y sus procesos, y el volcado), muy por debajo de 30.

## 5. Vigilancia barata

Hoy nadie se entera de nada de esto: Docker reinicia un contenedor muerto sin avisar, y `/up` solo dice que PHP-FPM responde, no que el *worker* esté vivo. Además, el *worker* se reinicia cada hora a propósito, así que el número de reinicios no sirve como señal.

| Opción | Qué detecta | Memoria en el VPS | Coste y decisión |
|---|---|---|---|
| **V1. Aviso de caída desde GitHub Actions.** Un *workflow* con `schedule` cada 15 minutos que hace `curl -fsS --max-time 10` a `https://api.kudos.dcerdan.es/up` y a la portada | API o *frontend* caídos | Ninguna | Gratis si el repositorio es público. GitHub avisa del fallo a quien modificó por última vez el `cron` del *workflow*. Limitaciones documentadas: puede retrasarse en horas de carga (sobre todo en punto) y, en un repositorio público, se desactiva tras 60 días sin actividad ([eventos de GitHub Actions](https://docs.github.com/en/actions/reference/workflows-and-actions/events-that-trigger-workflows#schedule)). Un servicio externo de *uptime* haría lo mismo, pero exige crear una cuenta (R10: lo decide el humano) |
| **V2. Script de cron en el VPS** (`deploy/monitor.sh`, cada 5 minutos). Comprueba: uso de `/` y de la raíz de Docker con `df` (aviso al 80 %, alarma al 90 %); `MemAvailable` de `/proc/meminfo`; `docker events --since 6m --until "$(date +%s)" --filter event=oom` (Docker solo devuelve los últimos 256 eventos, [`docker system events`](https://docs.docker.com/reference/cli/docker/system/events/)); el estado de salud de `nginx`, `postgres` y `redis`; y la antigüedad del job más viejo de `jobs` (si pasa de unos minutos, el *worker* está parado o atascado) | Disco, memoria, contenedores matados y *worker* parado | Ninguna fija: el script dura unos segundos | No hay buzón ni proveedor de correo (`MAIL_MAILER=log`, `Backend/.env.production.example:66`), así que **el canal lo elige el humano** (un *bot* de Telegram, `ntfy`, Healthchecks.io…; todos son servicios externos, R10). El script lo instala el humano en el VPS, como las copias |
| **V3. Endpoint de salud completo**, aparte de `/up` (base de datos, Redis, antigüedad de la cola y espacio libre del volumen de imágenes, respondiendo solo con el código de estado) | Lo mismo que V2 menos la memoria del VPS, pero visible para V1 sin canal nuevo | Ninguna: lo sirve el FPM que ya hay, con 2-3 consultas por comprobación | `/up` tiene que seguir siendo ligero: lo usan `deploy.sh` para dar por bueno un despliegue ([produccion.md](../infra/produccion.md) §3, `HEALTH_URL`) y el *healthcheck* de `nginx` cada 30 s (`Backend/compose.prod.yml:100-105`). Por eso no conviene colgar estas comprobaciones del evento `DiagnosingHealth` de `/up` (`vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php:223`): una cola atrasada tras migrar haría fallar el despliegue |
| **V4. Laravel Pulse** | Peticiones, jobs y consultas lentas, excepciones, uso de la caché y, con su proceso `pulse:check`, CPU, memoria y disco del servidor | Un proceso más de Laravel siempre arrancado para `pulse:check` (43 MB de RSS al arrancar, medido; en la práctica, un contenedor de 64-128M). Con el *ingest* de Redis, otro para `pulse:work` | Escribe en la base de datos después de cada petición y cada job (o en un *stream* de Redis, que con `allkeys-lru` y 64 MB podría perder entradas). El panel `/pulse` es de Livewire y se autoriza con la *gate* `viewPulse` sobre un usuario con sesión web, y la API no tiene rutas web ni sesiones (todo según la [documentación de Pulse](https://laravel.com/docs/12.x/pulse)). **No compensa ahora.** Se puede reconsiderar si se adopta la autenticación con cookie (issue 4 de [backend.md](backend.md)) |

**Recomendación:** V1 y V2 primero, porque cubren la caída, el disco, la memoria y los contenedores matados sin gastar memoria. V3 es un buen añadido si el humano prefiere no instalar un canal en el VPS.

**Estado:** V1 y V2 están hechas, con avisos por [ntfy](https://ntfy.sh): el *workflow* `.github/workflows/uptime.yml` y `deploy/monitor.sh`. Los OOM salen sobre todo del contador `oom_kill` del cgroup de cada contenedor, porque el búfer de 256 eventos de Docker se llena con los de los *healthchecks* en unos 6 minutos. Cómo se instala el script: [deploy/README.md](../../deploy/README.md) §11.

## 6. Comprobaciones para el humano

Desde `~/apps/kudos/Backend` en el VPS (la ruta de `deploy/backup-db.sh:5`). Son comandos de solo lectura. Con `dc` se abrevia `docker compose -f compose.prod.yml --env-file .env.production`. Conviene repetirlos al cabo de una semana para tener el ritmo real. `memory.peak` solo existe con *cgroup* v2 en núcleos recientes; si da error, basta con `docker stats`. `journalctl -k` puede necesitar `sudo`.

```bash
dc() { docker compose -f compose.prod.yml --env-file .env.production "$@"; }

# 1. Memoria actual y pico de cada contenedor desde que arrancó (cgroup v2: "cgroup2fs").
stat -fc %T /sys/fs/cgroup
docker stats --no-stream --format 'table {{.Name}}\t{{.MemUsage}}\t{{.MemPerc}}'
for s in app worker scheduler postgres redis nginx; do printf '%s ' "$s"; docker exec "kudos-$s-1" cat /sys/fs/cgroup/memory.peak; done

# 2. Contenedores matados por falta de memoria (M1, M3).
# --until no admite "now". Docker solo recuerda los últimos 256 eventos de todos los tipos (unos minutos
# con los healthchecks), así que el contador oom_kill del cgroup alcanza más atrás.
docker events --since 24h --until "$(date +%s)" --filter event=oom
for s in app worker scheduler postgres redis nginx; do printf '%s ' "$s"; grep oom_kill "/sys/fs/cgroup/system.slice/docker-$(docker inspect -f '{{.Id}}' "kudos-$s-1").scope/memory.events"; done
sudo journalctl -k --since "30 days ago" | grep -i -E "oom-kill|killed process"

# 3. Swap (M5).
swapon --show; free -m

# 4. Disco.
df -h /; docker system df; du -sh ~/backups/kudos
docker run --rm --pull never --network none -v kudos_storage-public:/data:ro --entrypoint sh kudos-api:latest -c 'du -sh /data/*'
dc exec -T postgres du -sh /var/lib/postgresql/18/docker/pg_wal

# 5. Tablas que crecen (C1, C2).
dc exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
SELECT relname, n_live_tup, pg_size_pretty(pg_total_relation_size(relid)) AS total
FROM pg_stat_user_tables ORDER BY pg_total_relation_size(relid) DESC LIMIT 12;
SELECT count(*) AS notificaciones, count(*) FILTER (WHERE read_at IS NULL) AS no_leidas, min(created_at) AS la_mas_antigua
FROM notifications;
SELECT count(*) AS fallidos, pg_size_pretty(pg_total_relation_size('failed_jobs')) AS total FROM failed_jobs;
SELECT pg_size_pretty(pg_database_size(current_database())) AS base_de_datos;
SQL

# 6. Redis (M4).
dc exec -T redis redis-cli INFO memory | grep -E 'used_memory_human|used_memory_peak_human|maxmemory_human|mem_not_counted_for_evict'
dc exec -T redis redis-cli INFO stats | grep -E 'evicted_keys|expired_keys'
dc exec -T redis redis-cli INFO persistence | grep -E 'rdb_last_bgsave_status|rdb_last_cow_size'
```

## 7. Lo que ya está bien

- **Los logs no pueden llenar el disco:** los de Docker rotan en los seis servicios sin depender del `daemon.json` del VPS (`Backend/compose.prod.yml:22-26`), y el de moderación guarda 30 días.
- **Los tokens caducados se purgan a diario** (`Backend/routes/console.php:93`) y las filas de `jobs` se borran al terminar.
- **Las imágenes del catálogo no se acumulan:** las variantes que dejan de usarse se borran al refrescar, las de TMDB se purgan a los 180 días y no entran en la copia diaria, porque se pueden volver a descargar.
- **Los proveedores sirven imágenes acotadas:** TMDB a `w780` y `w1280` (`Backend/app/Catalog/Providers/AbstractTmdbProvider.php:34-36`), IGDB a `t_1080p` (`Backend/app/Catalog/Providers/IgdbGameProvider.php:43` y `:46`) y Commons con `?width=` (`Backend/app/Catalog/Clients/CommonsClient.php:93`). Por eso el *worker* va holgado.
- **Las tareas programadas solo encolan:** ninguna pasa de 24 MB de Zend con 26.000 ítems, y tres procesos de Laravel a la vez caben de sobra en los 128M del *scheduler*.
- **PostgreSQL está bien dimensionado** para su límite (§4.3) y `max_connections` 30 deja margen de sobra.
- **PHP-FPM no ocupa memoria sin tráfico** (`pm = ondemand`) y recicla cada proceso cada 500 peticiones (`Backend/docker/prod/php-fpm.conf:6-10`).
- **La cola no está en Redis** (`Backend/compose.prod.yml:150`): una expulsión nunca pierde un job.
- **Las copias rotan y se validan:** 7 días, sin dejar copias a medias (`trap` en `deploy/backup-db.sh:19` y `deploy/backup-storage.sh:73`) y con `gzip -t` en la de imágenes (`:90`). `deploy/README.md` §8 ya advierte de que la copia del volumen entero (`STORAGE_SCOPE=all`) es solo puntual y estima unos 6 GB al tope del catálogo, en línea con los 5,05 GB medidos aquí (§3.2).

## 8. Issues propuestas para la etapa 2

Ordenadas por prioridad: primero lo que puede tirar un servicio y lo que da más con menos esfuerzo.

| Prioridad | Issue propuesta | Hallazgos | Esfuerzo | Depende de |
|---|---|---|---|---|
| 1 | **Backend: imágenes subidas con tope de píxeles y sin copia completa.** `getimagesize()` antes de decodificar en las subidas y en las URL (unos 25 MP), *throttle* con nombre en `PUT /profile` y `POST /proposals`, y el color dominante sacado de la imagen reducida. Tests con un PNG plano grande que pese poco | M1, M2 | S | — |
| 2 | **Decisión: retención de las notificaciones.** El humano fija cuánto se guardan las leídas y las no leídas, sin bajar de la ventana de la wishlist y teniendo en cuenta la exposición de motivos de la DSA y el apartado de conservación de la política de privacidad | C1 | S | — |
| 3 | **Backend: purga programada de `notifications` y `failed_jobs`.** La purga de notificaciones con la retención de la issue 2 y `queue:prune-failed --hours=720` a diario, con tests de que no borra lo que la wishlist necesita | C1, C2 | S | 2 |
| 4 | **Infra: vigilancia barata.** *Workflow* programado contra `/up` y la portada, y `deploy/monitor.sh` (disco, memoria, OOM, salud de los contenedores y antigüedad de la cola) con su línea de cron en `deploy/README.md`, que instala el humano. El humano elige antes el canal de avisos | V1, V2 | M | — |
| 5 | **Infra: memoria del *worker* y *swap*.** `memory_limit` de 384M solo en el *worker*, `memswap_limit` según lo que decida el humano tras la comprobación 3 de §6, y el comentario corregido de `compose.prod.yml` | M3, M5, M6 | S | — |
| 6 | **Backend: borrar avatares sustituidos e imágenes de propuestas rechazadas**, al sustituirlos o rechazarlas o con una purga programada | C4 | S | — |
| 7 | **Infra: margen de Redis.** Con las cifras de la comprobación 6 de §6: si hay expulsiones o la copia RDB se acerca al límite, subir el contenedor o bajar la caché de similares | M4 | S (evaluación) | — |
| 8 | **Backend: endpoint de salud completo**, separado de `/up` y vigilado por el *workflow* de la issue 4 | V3 | S | 4 |

Laravel Pulse no lleva issue: se reconsidera si se hace la issue 4 de [backend.md](backend.md) (autenticación con cookie), que traería las sesiones web que necesita su panel.

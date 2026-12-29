# Pipeline del catálogo (`app/Catalog`)

Importa películas y series (TMDB), videojuegos (IGDB y Steam), destinos (Wikidata y Commons) y álbumes (MusicBrainz, ListenBrainz y Cover Art Archive; la categoría aún no está dada de alta), y completa las descripciones con Wikidata y Wikipedia ES. Por qué funciona así: [../adr/0003-pipeline-catalogo.md](../adr/0003-pipeline-catalogo.md). Reglas de las APIs: [fuentes-externas.md](fuentes-externas.md) §1.

## 1. Objetivo

Importar novedades, enriquecer la descripción en español y los IDs cruzados, refrescar dentro de los 6 meses de TMDB e importar bajo demanda lo que no existe. Todo sin duplicados y sin llamar a APIs al servir páginas.

## 2. Archivos

| Carpeta | Qué hay |
|---|---|
| `app/Catalog/` | La importación (`CatalogImporter`), la búsqueda bajo demanda (`CatalogSearch`), las descripciones (`DescriptionResolver`) y qué proveedor lleva cada categoría (`CatalogProviderRegistry`) |
| `app/Catalog/Providers/` | El contrato y un proveedor por categoría: traducen la respuesta de la fuente a `CatalogItemData` |
| `app/Catalog/Clients/` | El HTTP de cada fuente: credenciales, cuota, reintentos |
| `app/Catalog/Support/` | Utilidades sin estado |
| `app/Jobs/Catalog/` | Lo que va a la cola `catalog`: buscar novedades, importar o refrescar un ítem, descargar sus imágenes y retirar lo caducado |
| `app/Console/Commands/Catalog/` | Los comandos `catalog:*`; sus opciones, con `--help` |

- El macro `Http::catalog()` (User-Agent, JSON, *timeout* y reintentos) se registra en `app/Providers/CatalogServiceProvider.php`.
- La calidad la calcula `app/Services/Items/ItemQualityScorer.php` ([../adr/0002-quality-score.md](../adr/0002-quality-score.md)). Una ficha sin descripción nunca llega al umbral.
- El job de importación recibe la **categoría** y no la clave del proveedor: películas y series comparten la clave `tmdb`, y es la categoría la que elige el proveedor.
- `DownloadItemImagesJob` recibe las URL de las imágenes porque el DTO no se guarda.
- `SoftFail` convierte en `null` un fallo de una fuente secundaria, pero nunca oculta una `StrayRequestException` de los tests.
- Los ajustes están en `config/catalog.php`, con su porqué al lado, y los del descubrimiento, en `config/discovery.php`.

## 3. Contratos

Cada fuente implementa [`CatalogProvider`](../../Backend/app/Catalog/Providers/CatalogProvider.php) y entrega [`CatalogItemData`](../../Backend/app/Catalog/CatalogItemData.php), un DTO inmutable que nunca lleva la respuesta en bruto (términos de TMDB):

- `key()`: la clave de `item_sources.provider`. Películas y series comparten `tmdb`; `recognizes(externalId)` dice, sin peticiones, de cuál es un ID (`movie:603`, `tv:1399`).
- `search(query)`: hasta unos 10 candidatos para la importación bajo demanda; pueden ser parciales.
- `fetch(externalId)`: la ficha completa en español. `null` solo si la fuente dice que no existe; un fallo temporal lanza una excepción, para no confundirlo con un 404.
- `fetchNew()`: solo los `external_id` de las novedades y los populares, página a página mientras se recorre. Los resultados sin ID o sin título se descartan en el listado, sin pedir su ficha.

## 4. Importación (`CatalogImporter::import(CatalogItemData): Item`)

1. **Buscar si existe:**
   1. por `item_sources (provider, external_id)`;
   2. si no, por `items.wikidata_id` **dentro de la misma categoría**. Si el QID existe en otra categoría, o ya lo tiene un ítem borrado o un ítem con otra ficha primaria del mismo proveedor, registra un aviso en el log e importa sin `wikidata_id` ni fuente `wikidata`: nunca se fusiona ni se quita el QID al otro ítem. Excepción: con `uniqueByWikidataId` (álbumes), la otra ficha del mismo proveedor es el mismo título, porque MusicBrainz fusiona sus fichas repetidas, y la nueva pasa a ser la primaria;
   3. si tampoco, se crea.

   **Nunca** se busca por nombre: es lo que causaba duplicados en el seeder antiguo. Un ítem borrado (soft delete) cuya fuente se vuelve a importar **no se resucita ni se actualiza**.
2. **Descripción** (`DescriptionResolver`), por este orden:
   1. `data.description` (del proveedor, en español);
   2. Wikipedia ES a través del *sitelink* `eswiki` del `wikidataId`;
   3. la descripción `es` de Wikidata (nunca `mul` ni `en`) más un resumen de atributos: la frase con mayúscula inicial y punto final, y después `Géneros`, `Dirección`, `Creación`, `Cadenas`, `Países`, `Duración` (`139 min`), `Temporadas`, `Desarrollo` y `Plataformas` (estas dos), en ese orden y solo los que existan. Por ejemplo: "Película de 1999 dirigida por David Fincher. Géneros: Drama. Dirección: David Fincher. Duración: 139 min.". Una plantilla con datos reales vale; "Item importado." no;
   4. la **descripción de respaldo** del proveedor (`data.fallbackDescription`; en videojuegos, el texto de Steam en inglés, con `description_source = steam` y la URL de la tienda con `?l=english`), solo como último recurso;
   5. `null`.

   Las respuestas de Wikidata (por QID) y de Wikipedia (por título) se cachean 7 días (`providers.wikimedia.cache_days`) en el *store* por defecto, también "no existe". Si Wikimedia falla, no se aborta la importación: se deja un aviso en el log y se pasa al siguiente paso (el fallo no se cachea, así que el siguiente refresco lo reintenta). El proveedor de destinos ya descarga la entidad completa para construir la ficha y deja su resumen (`eswiki` y descripción `es`) en esa misma caché (`WikidataEntityCache`, clave `catalog:wikidata:entity:{qid}`), así que el resolver no la vuelve a pedir: hay **un solo** `wbgetentities` por destino.
3. **Guardar en una transacción:**
   - `items`: `name`, `original_title`, `description` + fuente + URL, `released_at`, `attributes`, `popularity`, `gallery`, `trailer`, `landmarks` (destinos), `watch_providers` y su fecha (películas y series), `wikidata_id`, `slug` (solo al crear), `last_synced_at = now()` y `creator_id = null`;
   - `status = active` **solo al crear**. Al refrescar un ítem existente se actualizan los datos pero su `status` no se toca: un ítem desactivado a mano o por un 404 sigue inactivo (lo reactiva un admin) y los borrados nunca vuelven;
   - si el proveedor ya no trae descripción, se conserva la de otra fuente (Wikipedia, Wikidata, manual) en lugar de borrarla; la del propio proveedor sí se borra (términos de TMDB);
   - si falla la consulta de los lugares de interés, `data.landmarks` es `null` y el destino conserva los que tenía; una lista vacía sí los borra. Lo mismo con `data.gallery`: el proveedor de destinos da siempre `null`, porque su galería la busca `catalog:sync-place-photos`;
   - `item_sources`: el proveedor principal (`is_primary = true`, y es la única primaria del ítem) y, si lo hay, Wikidata (`is_primary = false`). Si el proveedor es Wikidata (destinos), su fuente es la principal y no se añade ni se borra otra de Wikidata;
   - además, las **fuentes secundarias** del proveedor (`data.secondarySources`; por ejemplo, la página de Steam de un juego de IGDB), siempre con `is_primary = false`. Si la fuente ya pertenece a otro ítem no se mueve (aviso en el log); si el proveedor da otro ID para el mismo proveedor secundario, sustituye al anterior. Un proveedor que deja de tenerla la manda a `null` y se borra: un juego que pierde su appid pierde su fuente `steam`. Las de otros proveedores no se tocan.
   - `people`, `person_sources` e `item_credits`: las personas del detalle (`data.people`), a las que se reconoce por su ID en la fuente, nunca por el nombre. Quien deja de salir en él conserva el título en su filmografía, sin posición: puede haber bajado del décimo puesto del reparto. Si ya no participa, lo quita el refresco de su ficha.
4. **Imágenes** (póster y banner), fuera de la transacción. Las de la galería y las de los lugares de interés no se descargan: se enlazan desde el CDN de la fuente.
   - las hace `DownloadItemImagesJob(itemId, images)`; solo se descargan si cambian o faltan (la ruta lleva el hash de la URL: `items/{categoría}/{id}/{md5(url)}-{thumb|banner}.webp`);
   - con `RemoteImageDownloader::downloadToTemp()` + `MediaManager::processItemVariants()`;
   - cada entrada guarda `role` (`poster`/`banner`), `license`, `author` y `source_url`;
   - si una falla, se registra un aviso y se sigue; si fallan todas, se conservan las actuales. Si fallan todas y el ítem **no tenía ninguna**, el job lanza una `RuntimeException` para que la cola lo reintente con su *backoff* (3 intentos); si el fallo es un 429 (`RemoteImageRateLimitedException`), libera el trabajo con el `Retry-After` del servidor (60 s si no lo da) en lugar de guardar una lista vacía;
   - las imágenes que ya no están en la lista se borran del disco (solo las de `items/{categoría}/{id}/`).
5. **`quality_score`** lo recalcula el hook `saving` del modelo; sin descripción nunca llega al umbral.
6. **Idempotente:** el mismo DTO dos veces no crea filas ni vuelve a descargar.
7. **Importación concurrente:** si otro proceso (el worker o una importación bajo demanda) crea la misma fuente, el mismo QID o la misma persona entre la búsqueda y el INSERT, salta `UniqueConstraintViolationException`, la transacción se deshace y `import()` se repite una vez: la búsqueda encuentra ya el ítem y lo actualiza. La fuente primaria nueva se inserta sin `updateOrCreate` para que la colisión salte en lugar de moverse a un ítem duplicado.

## 5. Refresco y cumplimiento de TMDB

- **`catalog:fetch-new`** (diario): encola un `FetchNewCatalogItemsJob` por categoría (el comando no llama a TMDB); el job recorre `fetchNew()` y encola un `ImportCatalogItemJob` solo por los `external_id` **nuevos**: `--limit` (`CATALOG_IMPORT_LIMIT`) cuenta ítems nuevos. Los que ya existen en la categoría (borrados incluidos) se descartan con una consulta a `item_sources` por bloque de 50 candidatos, y se sigue paginando hasta reunir `limit` nuevos o hasta que el proveedor para solo (su `MAX_PAGES` o el fin del listado). El refresco de lo existente queda en `catalog:refresh`. `$timeout` de 170 s (TMDB puede recorrer sus 500 páginas en serie si casi todo lo popular ya existe; el `retry_after` de la cola es 180 s). Las categorías con `manual_fetch_new` (destinos y música) las omite `--all`; con `--category` el listado (una consulta SPARQL por país: el listado completo dura unos 25 minutos; con `--limit=40` solo se consulta España, unos segundos) se hace en el proceso del comando (`dispatchSync`) y solo las importaciones van a la cola, porque el job corta a los 170 s (`$timeout`). Al contar solo los nuevos, repetir el comando sigue por los países siguientes en lugar de volver a España.
- **`catalog:refresh`** (diario): toma hasta `--batch` ítems con `last_synced_at` anterior a `--older-than` días (150 por defecto, con margen frente a los 180 de TMDB; cada categoría puede fijar el suyo con `catalog.categories.{slug}.refresh_older_than_days`: destinos, 90, refresco trimestral; `--older-than` lo fija para todas; `--older-than=0` toma todos los ya sincronizados y `--category=` limita a un slug con proveedor, de modo que `--category=videojuegos --older-than=0` reimporta una categoría entera y regenera sus imágenes cuando cambia el tamaño que se pide al proveedor), los más antiguos primero, y encola un `ImportCatalogItemJob` por cada uno. Incluye los inactivos (siguen inactivos) y excluye los borrados. El lote por defecto es `catalog.refresh_batch`, que explica de dónde sale su valor: si sube `kudos.imports.max_new_items` o hay más importaciones de valoraciones, sube también el lote. Registra un aviso en el log si quedan pendientes tras el lote.
- **`catalog:sync-people`** (diario): encola un `SyncPersonJob` por cada persona con `catalog.people.min_titles` títulos visibles o más que no tenga ficha, o la tenga con más de 150 días. El umbral evita una petición por cada nombre del reparto.
  - Los créditos de la persona completan sus relaciones con ítems que ya están en el catálogo; nunca importan títulos. El detalle del ítem manda sobre ellos.
  - Si TMDB responde 404, la persona se borra: el siguiente refresco de sus ítems trae la correcta.
  - Los ítems que ya estaban en el catálogo no tienen personas hasta que se refrescan. Para no esperar, `catalog:refresh --older-than=0` con `--category=peliculas` y con `--category=series`, y `catalog:sync-people` cuando se vacíe la cola.
- **`catalog:sync-relations`** (semanal): encola un `SyncItemRelationsJob` por cada 50 ítems con `wikidata_id`, que sustituye sus `item_relations` por las de Wikidata. Si el lote falla, conserva las que tenía. Un ítem recién importado sale enseguida en las relaciones de los demás; las suyas llegan en la siguiente pasada.
  - **Quitar una relación que está mal en Wikidata:** añadirla a `discovery.relations` y desplegar. En `excluded_pairs` va una suelta: el QID de la ficha que la declara y el de destino, que también puede ser una saga. En `excluded_targets`, una entidad que no tiene que relacionar a nadie. Desaparece en la siguiente pasada, o al lanzar el comando a mano, y no vuelve.
- **`catalog:sync-watch-providers`** (diario): encola un `SyncWatchProvidersJob` por cada película o serie activa cuyas plataformas no se han consultado en `catalog.watch_providers.refresh_days` días, primero las que nunca se han consultado y hasta `catalog.watch_providers.batch`. Va aparte de `catalog:refresh` porque la disponibilidad cambia mucho antes que el resto de la ficha.
  - Solo cambia `watch_providers` y su fecha: ni `last_synced_at`, que cuenta para los 180 días, ni `updated_at`, que es la fecha del sitemap.
  - Un 404 vacía las plataformas, pero no desactiva el ítem: eso lo decide `catalog:refresh`. Con cualquier otro fallo se conservan las que había.
- **`catalog:sync-climate`** (diario): encola un `SyncClimateJob` por cada destino activo con coordenadas cuyo clima no se ha consultado, hasta `catalog.climate.batch`. Va aparte de `catalog:refresh` porque son medias de 25 años: cada destino se pide una sola vez, tenga clima o no.
  - Un corte no pierde nada: los que falten o fallen siguen pendientes para el día siguiente. El catálogo entero (unos 2.100 destinos) tarda unos 5 días.
  - Si NASA POWER falla en varios destinos seguidos, se deja de consultar durante un rato (`catalog.providers.nasa_power`) y los jobs que queden terminan sin llamarla, para no retrasar el resto de la cola `catalog`. Se avisa en el log una vez.
  - Como las plataformas, no cambia `last_synced_at` ni `updated_at`.
- **`catalog:sync-place-photos`** (diario): encola un `SyncPlacePhotosJob` por cada destino activo con coordenadas sin fotos buscadas, o buscadas hace `catalog.places.photos.refresh_days` días, hasta `catalog.places.photos.batch`. Se repite porque las fotos se enlazan y en Commons se borran o se renombran. Los criterios están en [fuentes-externas.md](fuentes-externas.md) §4.
  - No importa pasarlo varias veces: el job es único por destino, y los que fallan siguen pendientes.
  - Los jobs se reparten a uno cada 30 segundos, porque el buscador de Commons se satura a menudo. Cuando pasa, o si Wikimedia responde 429, ningún destino vuelve a consultarla durante unos minutos (o lo que pida `Retry-After`, si es más): los jobs se aplazan hasta después de la pausa, repartidos y sin repetir las búsquedas que ya respondieron. La pausa solo afecta a este job, no a las importaciones.
  - Aplazarse no gasta intentos; solo cuentan los fallos (3), incluidas las veces que el job mata al worker. A las 10 horas de encolarse, un job ya no se aplaza más: termina sin error y el destino sigue pendiente para el día siguiente, así que dos tandas no se acumulan.
  - Si un admin descarta una foto, no vuelve, y se encola el destino para buscar otra. La galería la pierde en el momento; la portada, cuando llega la nueva.
- **`catalog:repair-places`** (lo lanza el humano cuando cambian las reglas del alcance de los destinos; ver [../infra/operacion.md](../infra/operacion.md) §6): con `WikidataPlaceProvider::classify()` retira (`inactive`) las ciudades fuera del alcance y los duplicados, y encola un `ImportCatalogItemJob` por los destinos sin foto o sin `region`. `--dry-run` lista sin cambiar nada; si WDQS falla, no cambia nada y sale con error. No está programado.
- **404 del proveedor:** `status = inactive` y aviso en el log. No se borra, porque puede tener votos.
- **`catalog:purge-stale`** (semanal, red de seguridad): encola `PurgeStaleCatalogItemsJob` por bloques. Los ítems de TMDB (con fuente `tmdb`) sin refrescar en más de 180 días, **incluidos los borrados**, pasan a inactivos, se vacían sus campos procedentes de TMDB (la sinopsis si su `description_source` es `tmdb`, `attributes`, `popularity`, `gallery`, `trailer` y `watch_providers`), se borran sus relaciones con personas y **se borran sus imágenes de TMDB** del disco y de `images`. Conserva el nombre, el título original, la fecha, el slug y las fuentes, y lo que no viene de TMDB (descripción de Wikipedia/Wikidata o manual, imágenes propias). Un ítem purgado vuelve a refrescarse con `catalog:refresh`, pero sigue `inactive` hasta que lo reactive un admin.
  - Con las personas, el propio comando borra las que no se han refrescado en 180 días y las que no tienen ningún título, y vacía las fichas con más de 180 días de quien sigue en algún reparto. Las que se quedan sin títulos en esa misma pasada, porque los jobs las sueltan después, caen en la siguiente.
- **Memoria:** los comandos programados solo encolan, salvo las purgas con `DELETE` directos. El scheduler tiene 128M ([../infra/produccion.md](../infra/produccion.md) §2).

## 6. Tareas programadas y colas

Qué se ejecuta y cuándo está en [`routes/console.php`](../../Backend/routes/console.php), y lo lista `artisan schedule:list`.

- Las tareas del catálogo y los recálculos solo encolan; las purgas (`*:prune`, y la de personas de `catalog:purge-stale`) borran en el propio *scheduler*.
- Los jobs del catálogo se intentan tres veces, salvo `SyncPlacePhotosJob` (§5) y lo que se dice abajo de `ImportCatalogItemJob`, y su `$timeout` prevalece sobre las opciones del worker: 170 s en `FetchNewCatalogItemsJob` y 120 s en los demás. Ninguno puede llegar al `retry_after` de la cola (180 s), o el trabajo se ejecutaría dos veces.
- `ImportCatalogItemJob` es único por (categoría, `external_id`) durante 1 h, y una `UnexpectedValueException` o una `InvalidArgumentException` lo manda a `failed_jobs` sin reintentos. Con una fuente saturada (`SourceBusyException`, hoy solo MusicBrainz) vuelve a la cola con esperas de minutos, sin ocupar el worker: por eso admite 8 intentos, pero solo 3 fallos (`$maxExceptions`).

## 7. Importación bajo demanda

Las dos rutas están en el grupo `auth:sanctum` + `not_banned`. Los límites son `RateLimiter::for()` con nombre en `AppServiceProvider` (por usuario y minuto) y responden 429 con `{"error": {"code": "too_many_requests", "message"}}` y las cabeceras `Retry-After` y `X-RateLimit-*`.

- **`GET /api/catalog/search?category={slug}&q={texto}`** (`throttle:catalog-search`, 10 por minuto):
  - `category` debe ser una categoría activa con proveedor que admita la importación bajo demanda (`CatalogProviderRegistry::supportsOnDemand()`; las de `on_demand = false`, como destinos, responden 422 y `has_catalog_provider` es false); `q`, de 2 a 100 caracteres (422 si no);
  - llama a `provider->search()` y devuelve `{"data": [...], "meta": {"category", "query"}}`; cada candidato lleva `external_id`, `name`, `original_title`, `released_at`, `year`, `description`, `source_url`, `exists` e `item_id`;
  - `exists` es true si hay un ítem de Kudos (aunque esté inactivo o borrado) enlazado a `item_sources (provider, external_id)`; `item_id` es su id solo si está activo y sin borrar (si no, `null`: el frontend muestra "No disponible");
  - los candidatos se cachean 10 minutos por `(categoría, q normalizada)` en el store por defecto (Redis en producción); `exists` e `item_id` **no** se cachean (se calculan en cada petición); un fallo de la fuente no se cachea.
- **`POST /api/catalog/import`** con `{category, external_id}` (`throttle:catalog-import`, 5 por minuto; `external_id` debe ser reconocido por el proveedor de la categoría, p. ej. `movie:603`):
  - un candado por `(proveedor, external_id)` (`catalog:on-demand-import:…`) serializa las importaciones simultáneas del mismo título; si la espera (`lock_wait_seconds`) se agota, 503;
  - si ya hay una fuente `(provider, external_id)`, no se llama al proveedor; si no, de forma síncrona `provider->fetch()` + `DescriptionResolver` + `CatalogImporter::import()`, y **se encola siempre** `DownloadItemImagesJob($itemId, $images)`;
  - **201** `{"message", "data": <ItemDetailResource>}` si se ha creado (el frontend muestra el *placeholder* hasta que llegan las imágenes); **200** `{"message", "data": {"item_id"}}` si ya existía y está activo, sin duplicar (también si coincide por QID con un ítem existente);
  - **409** `conflict` si existe pero está inactivo o borrado (su ficha daría 403 a un usuario normal); **404** `not_found` si la fuente no tiene el título; **503** `catalog_unavailable` si la fuente falla (error HTTP, sin conexión, sin token) o hay otra importación del mismo título en curso (la búsqueda usa el mismo 503);
  - `creator_id` queda `null` (lo crea el sistema); en el log (`Catálogo: importación bajo demanda.`) se registra `user_id`, categoría, `external_id`, resultado e `item_id`.
- **Timeout corto:** durante la petición, `catalog.on_demand.timeout_seconds` (5) y `retry_times` (1, un solo intento) sustituyen a `catalog.http.*`, que se restauran al terminar. Como la macro `Http::catalog()` los lee en cada llamada, afecta a TMDB, IGDB, Steam, Wikidata, Wikipedia y Commons. La espera al RateLimiter de cada proveedor queda acotada a `catalog.on_demand.max_throttle_wait_seconds` (5 s; si hace falta más, 503). Solo se envuelven las llamadas al proveedor y al resolver, nunca `CatalogImporter::import()`. En los tests, una petición sin falsear sigue lanzando `StrayRequestException` (no se convierte en 503).

## 8. Pruebas

Siempre con `Http::fake()` y fixtures ([../backend/testing.md](../backend/testing.md) §5). Para la verificación manual hace falta un `TMDB_API_TOKEN` real en `Backend/.env`, y **solo** lo pone el humano.

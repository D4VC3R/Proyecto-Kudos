# Pipeline del catálogo (`app/Catalog`)

Importa películas y series (TMDB), videojuegos (IGDB y Steam) y destinos (Wikidata y Commons), y completa las descripciones con Wikidata y Wikipedia ES. Por qué funciona así: [../adr/0003-pipeline-catalogo.md](../adr/0003-pipeline-catalogo.md). Reglas de las APIs: [fuentes-externas.md](fuentes-externas.md) §1.

## 1. Objetivo

Importar novedades, enriquecer la descripción en español y los IDs cruzados, refrescar dentro de los 6 meses de TMDB e importar bajo demanda lo que no existe. Todo sin duplicados y sin llamar a APIs al servir páginas.

## 2. Archivos

```
Backend/app/Catalog/
├── CatalogImporter.php                    # upsert idempotente: DTO → Item + ItemSource
├── CatalogProviderRegistry.php            # proveedor por categoría, según config
├── CatalogSearch.php                      # candidatos de la fuente, cacheados, marcados con exists e item_id
├── CatalogItemData.php                    # DTO readonly normalizado
├── DescriptionResolver.php
├── WikidataEntityCache.php                # resumen cacheado de la entidad de Wikidata (eswiki y descripción es)
├── CallsProvidersOnDemand.php             # timeout corto y un solo intento (catalog.on_demand) y traducción de fallos a CatalogUnavailableException
├── CatalogUnavailableException.php        # la fuente falla, no responde o no está configurada
├── Providers/
│   ├── CatalogProvider.php
│   ├── RecognizesExternalIds.php          # interfaz opcional: el proveedor reconoce un external_id sin peticiones; la usa catalog:import
│   ├── NormalizesProviderPayload.php      # `text()`, `names()`, `withoutEmpty()` e `image()` comunes a los proveedores y al resolver
│   ├── InterleavedPager.php               # recorre varios listados paginados a la vez, sin duplicados y hasta un límite (`fetchNew` de TMDB e IGDB)
│   ├── AbstractTmdbProvider.php           # base común (mapeo, imágenes, géneros, paginación)
│   ├── TmdbMovieProvider.php
│   ├── TmdbTvProvider.php                 # comparte TmdbClient
│   ├── IgdbGameProvider.php               # videojuegos (descripción de SteamStoreClient, QID por haswbstatement)
│   └── WikidataPlaceProvider.php          # destinos (SPARQL por país, foto de Commons con licencia; el autor, si Commons exige atribución)
├── Clients/
│   ├── TmdbClient.php                     # token, rate limit, idioma
│   ├── WikidataClient.php                 # wbgetentities (+ label()) y SPARQL
│   ├── CommonsClient.php                  # imageinfo (licencia, autor y página)
│   ├── WikipediaClient.php                # resumen ES con respaldo en la Action API
│   ├── IgdbClient.php                     # token de Twitch (cacheado, renovado ante un 401) y Apicalypse
│   ├── SteamStoreClient.php               # appdetails sin clave (solo short_description en español, 1 cada 2 s)
│   ├── RetryPolicy.php                    # cuándo reintentar (429, 5xx, conexión) y la espera (lineal; respeta Retry-After con tope)
│   ├── ThrottlesRequests.php              # RateLimiter por proveedor
│   └── UsesWikimediaQuota.php             # la cuota compartida de Wikimedia (`catalog:wikimedia`) y la petición a MediaWiki con sus errores; la usan Wikidata, Wikipedia, Commons y las descargas de fotos de Commons (solo la cuota)
└── Support/
    ├── SoftFail.php                       # `attempt()`, `orNull()` y `rememberNullable()`/`putNullable()` (caché que también guarda null); nunca oculta una `StrayRequestException`
    ├── Qid.php                            # validación de QID de Wikidata y extracción de la URI de entidad
    ├── Sources.php                        # claves de las fuentes (`tmdb`, `igdb`, `steam`, `wikidata`, `wikipedia_es`) y constantes compartidas
    └── Html.php                           # `plainText()` de un fragmento HTML (Commons y Steam)

Backend/app/Data/OnDemandImportResult.php                     # resultado de la importación bajo demanda (created, existing, unavailable, not_found)
Backend/app/Actions/Items/ImportCatalogItemOnDemandAction.php # importación síncrona bajo demanda, con candado por título

Backend/app/Jobs/Catalog/
├── ImportCatalogItemJob.php           # cola "catalog": ImportCatalogItemJob(categorySlug, externalId); importa o refresca un ítem
├── DownloadItemImagesJob.php          # cola "catalog": DownloadItemImagesJob(itemId, images); descarga las imágenes de un ítem
├── FetchNewCatalogItemsJob.php        # cola "catalog": FetchNewCatalogItemsJob(categorySlug, limit); fetchNew() y un ImportCatalogItemJob por ítem **nuevo**
└── PurgeStaleCatalogItemsJob.php      # cola "catalog": PurgeStaleCatalogItemsJob(itemIds); desactiva y limpia los datos de TMDB caducados

Backend/app/Console/Commands/Catalog/
├── FetchNewCommand.php                # catalog:fetch-new {--category=} {--all} {--limit=}
├── RefreshCommand.php                 # catalog:refresh {--older-than=} {--category=} {--batch=}   (por defecto, catalog.refresh_older_than_days = 150 y catalog.refresh_batch = 2000)
├── PurgeStaleCommand.php              # catalog:purge-stale
├── ImportOneCommand.php               # catalog:import {provider} {externalId}
└── RepairPlacesCommand.php            # catalog:repair-places {--dry-run}   (un solo uso, lo lanza el humano: retira destinos fuera del alcance y duplicados y reimporta los que no tienen foto o región)
```

El macro `Http::catalog()` (User-Agent, JSON, *timeout* y reintentos) se registra en `app/Providers/CatalogServiceProvider.php`.

La calidad la calcula `app/Services/Items/ItemQualityScorer.php` ([../adr/0002-quality-score.md](../adr/0002-quality-score.md)). Una ficha sin descripción nunca llega al umbral (tope de `min_quality_for_discovery` − 1).

El job de importación recibe la **categoría** y no la clave del proveedor: películas y series comparten la clave `tmdb`, y es la categoría (`CatalogProviderRegistry::forCategory()`) la que elige el proveedor. `DownloadItemImagesJob` recibe las URL de las imágenes porque el DTO no se persiste.

## 3. Contratos

```php
interface CatalogProvider
{
    /** Clave tal como se guarda en item_sources.provider (p. ej. 'tmdb'). */
    public function key(): string;

    /** Candidatos para la importación bajo demanda (~10 como máximo; pueden ser parciales). */
    public function search(string $query): array;              // CatalogItemData[]

    /** Ficha completa en español. null si la fuente devuelve 404. */
    public function fetch(string $externalId): ?CatalogItemData;

    /** Novedades y populares para la importación periódica (pueden ser parciales, como los de search(); la ficha completa la da fetch()). */
    public function fetchNew(int $limit): iterable;            // de CatalogItemData
}

final readonly class CatalogItemData
{
    public function __construct(
        public string  $provider,          // 'tmdb'
        public string  $externalId,        // 'movie:603'
        public string  $categorySlug,      // 'peliculas'
        public string  $name,              // en español (o el original si no hay)
        public ?string $originalTitle,
        public ?string $description,       // ya en español; null si no hay
        public ?string $descriptionSource, // 'tmdb' | 'steam' | 'wikipedia_es' | 'wikidata' | null
        public ?string $descriptionUrl,
        public ?string $releasedAt,        // 'Y-m-d'
        public array   $attributes,        // claves según attribute_schema
        public float   $popularity,
        public ?string $wikidataId,
        public ?string $sourceUrl,         // ficha pública en la fuente
        public array   $images,            // [['url', 'role' => 'poster'|'banner', 'license', 'author', 'source_url']]
        // Opcionales (al final y con valor por defecto)::
        public array   $secondarySources = [],          // [['provider' => 'steam', 'external_id' => '1145360', 'url' => '…']], nunca primarias
        public ?string $fallbackDescription = null,     // último recurso de la cadena (Steam en inglés)
        public ?string $fallbackDescriptionSource = null,
        public ?string $fallbackDescriptionUrl = null,  // la página de la tienda con ?l=english
    ) {}
}
```

## 4. Importación (`CatalogImporter::import(CatalogItemData): Item`)

1. **Buscar si existe:**
   1. por `item_sources (provider, external_id)`;
   2. si no, por `items.wikidata_id` **dentro de la misma categoría**. Si el QID existe en otra categoría, o ya lo tiene un ítem borrado o un ítem con otra ficha primaria del mismo proveedor, registra un aviso en el log e importa sin `wikidata_id` ni fuente `wikidata`: nunca se fusiona ni se quita el QID al otro ítem;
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
   - `items`: `name`, `original_title`, `description` + fuente + URL, `released_at`, `attributes`, `popularity`, `wikidata_id`, `slug` (solo al crear), `last_synced_at = now()` y `creator_id = null`;
   - `status = active` **solo al crear**. Al refrescar un ítem existente se actualizan los datos pero su `status` no se toca: un ítem desactivado a mano o por un 404 sigue inactivo (lo reactiva un admin) y los borrados nunca vuelven;
   - si el proveedor ya no trae descripción, se conserva la de otra fuente (Wikipedia, Wikidata, manual) en lugar de borrarla; la del propio proveedor sí se borra (términos de TMDB);
   - `item_sources`: el proveedor principal (`is_primary = true`, y es la única primaria del ítem) y, si lo hay, Wikidata (`is_primary = false`). Si el proveedor es Wikidata (destinos), su fuente es la principal y no se añade ni se borra otra de Wikidata;
   - además, las **fuentes secundarias** del proveedor (`data.secondarySources`; por ejemplo, la página de Steam de un juego de IGDB), siempre con `is_primary = false`. Si la fuente ya pertenece a otro ítem no se mueve (aviso en el log); si el proveedor da otro ID para el mismo proveedor secundario, sustituye al anterior. Las secundarias que el proveedor **declara** (`DeclaresSecondaryProviders`; IGDB declara `steam`) y que ya no vienen en el DTO se borran: un juego que pierde su appid pierde su fuente `steam`. Las que el proveedor no declara y la de Wikidata no se tocan.
4. **Imágenes**, fuera de la transacción:
   - las hace `DownloadItemImagesJob(itemId, images)`; solo se descargan si cambian o faltan (la ruta lleva el hash de la URL: `items/{categoría}/{id}/{md5(url)}-{thumb|banner}.webp`);
   - con `RemoteImageDownloader::downloadToTemp()` + `MediaManager::processItemVariants()`;
   - cada entrada guarda `role` (`poster`/`banner`), `license`, `author` y `source_url`;
   - si una falla, se registra un aviso y se sigue; si fallan todas, se conservan las actuales. Si fallan todas y el ítem **no tenía ninguna**, el job lanza una `RuntimeException` para que la cola lo reintente con su *backoff* (3 intentos); si el fallo es un 429 (`RemoteImageRateLimitedException`), libera el trabajo con el `Retry-After` del servidor (60 s si no lo da) en lugar de guardar una lista vacía;
   - las imágenes que ya no están en la lista se borran del disco (solo las de `items/{categoría}/{id}/`).
5. **`quality_score`** lo recalcula el hook `saving` del modelo; sin descripción nunca llega al umbral.
6. **Idempotente:** el mismo DTO dos veces no crea filas ni vuelve a descargar.
7. **Importación concurrente:** si otro proceso (el worker o una importación bajo demanda) crea la misma fuente o el mismo QID entre la búsqueda y el INSERT, salta `UniqueConstraintViolationException`, la transacción se deshace y `import()` se repite una vez: la búsqueda encuentra ya el ítem y lo actualiza. La fuente primaria nueva se inserta sin `updateOrCreate` para que la colisión salte en lugar de moverse a un ítem duplicado.

## 5. Refresco y cumplimiento de TMDB

- **`catalog:fetch-new`** (diario): encola un `FetchNewCatalogItemsJob` por categoría (el comando no llama a TMDB); el job pide `fetchNew()` sin tope y encola un `ImportCatalogItemJob` solo por los `external_id` **nuevos**: `--limit` (`CATALOG_IMPORT_LIMIT`) cuenta ítems nuevos. Los que ya existen en la categoría (borrados incluidos) se descartan con una consulta a `item_sources` por bloque de 50 candidatos, y se sigue paginando hasta reunir `limit` nuevos o hasta que el proveedor para solo (su `MAX_PAGES` o el fin del listado). El refresco de lo existente queda en `catalog:refresh`. `$timeout` de 170 s (TMDB puede recorrer sus 500 páginas en serie si casi todo lo popular ya existe; el `retry_after` de la cola es 180 s). Las categorías con `manual_fetch_new` (destinos) las omite `--all`; con `--category` el listado (una consulta SPARQL por país: el listado completo dura unos 25 minutos; con `--limit=40` solo se consulta España, unos segundos) se hace en el proceso del comando (`dispatchSync`) y solo las importaciones van a la cola, porque el job corta a los 170 s (`$timeout`). Al contar solo los nuevos, repetir el comando sigue por los países siguientes en lugar de volver a España.
- **`catalog:refresh`** (diario): toma hasta `--batch` ítems con `last_synced_at` anterior a `--older-than` días (150 por defecto, con margen frente a los 180 de TMDB; cada categoría puede fijar el suyo con `catalog.categories.{slug}.refresh_older_than_days`: destinos, 90, refresco trimestral; `--older-than` lo fija para todas; `--older-than=0` toma todos los ya sincronizados y `--category=` limita a un slug con proveedor, de modo que `--category=videojuegos --older-than=0` reimporta una categoría entera y regenera sus imágenes cuando cambia el tamaño que se pide al proveedor), los más antiguos primero, y encola un `ImportCatalogItemJob` por cada uno. Incluye los inactivos (siguen inactivos) y excluye los borrados. El lote por defecto es `catalog.refresh_batch` (`CATALOG_REFRESH_BATCH`, 2000): `fetch-new` solo trae ítems nuevos (hasta ~600 de TMDB y ~300 juegos al día hasta agotar sus listados) y todos cumplen 150 días en la misma ventana de unos 30 antes de los 180 de TMDB, así que el pico llega a ~900 refrescos al día; a largo plazo (~26.000 ítems) bastan unos 170. El resto del lote es para los títulos que crean las importaciones de valoraciones (hasta 500 cada una): en el pico quedan ~1100 al día, unas 66 importaciones completas cada 30 días. Si sube `kudos.imports.max_new_items` o hay más importaciones, sube también el lote. Registra un aviso en el log si quedan pendientes tras el lote.
- **`catalog:repair-places`** (lo lanza el humano cuando cambian las reglas del alcance de los destinos; ver [../infra/produccion.md](../infra/produccion.md) §8): con `WikidataPlaceProvider::classify()` retira (`inactive`) las ciudades fuera del alcance y los duplicados, y encola un `ImportCatalogItemJob` por los destinos sin foto o sin `region`. `--dry-run` lista sin cambiar nada; si WDQS falla, no cambia nada y sale con error. No está programado.
- **404 del proveedor:** `status = inactive` y aviso en el log. No se borra, porque puede tener votos.
- **`catalog:purge-stale`** (semanal, red de seguridad): encola `PurgeStaleCatalogItemsJob` por bloques. Los ítems de TMDB (con fuente `tmdb`) sin refrescar en más de 180 días, **incluidos los borrados**, pasan a inactivos, se vacían sus campos procedentes de TMDB (la sinopsis si su `description_source` es `tmdb`, `attributes` y `popularity`) y **se borran sus imágenes de TMDB** del disco y de `images`. Conserva el nombre, el título original, la fecha, el slug y las fuentes, y lo que no viene de TMDB (descripción de Wikipedia/Wikidata o manual, imágenes propias). Un ítem purgado vuelve a refrescarse con `catalog:refresh`, pero sigue `inactive` hasta que lo reactive un admin.
- **Memoria:** los comandos programados solo encolan. El scheduler tiene 128M ([../infra/produccion.md](../infra/produccion.md) §2).

## 6. Tareas programadas (`routes/console.php`)

| Comando | Frecuencia | Notas |
|---|---|---|
| `affinities:recalculate` | Diaria, 02:00 | Personas afines de quienes han cambiado sus votos, en bloques de 100 ([arquitectura.md](../backend/arquitectura.md) §2) |
| `items:recalculate-stats` | Diaria, 03:00 | Medias y `bayes_score` |
| `items:recalculate-quality` | Semanal, lunes 03:30 | Por si cambian las reglas |
| `catalog:fetch-new --all` | Diaria, 04:00 | `CATALOG_IMPORT_LIMIT` por categoría |
| `catalog:refresh` | Diaria, 05:00 | `CATALOG_REFRESH_BATCH` (2000) |
| `catalog:purge-stale` | Semanal, domingo 05:30 | |
| `wishlist:notify-releases` | Diaria, 06:00 | Aviso de estreno de la wishlist; encola en default |
| `notifications:prune` | Diaria, 02:40 | Purga de notificaciones con los plazos de `kudos.notifications`; borra en el propio *scheduler*, sin encolar |
| `imports:prune` | Diaria, 02:45 | Cierra las importaciones de valoraciones abandonadas (`kudos.imports.retention_days`) y borra sus filas en el *scheduler* |
| `queue:prune-failed --hours=720` | Diaria, 02:50 | Purga de los jobs fallidos con más de 30 días; borra en el *scheduler* |
| `connection-breaks:prune` | Diaria, 02:55 | Purga de las conexiones rotas al pasar el plazo de `affinity.connections`; no es un comando, borra en el *scheduler* |
| `conversations:prune` y `reported-messages:prune` | Diarias, 02:30 y 02:35 | Purga de las conversaciones cerradas y de la copia de los mensajes reportados, con los plazos de `kudos.chat`; no son comandos, borran en el *scheduler* |

Todas llevan `withoutOverlapping()`.

Los cuatro jobs de `app/Jobs/Catalog/` declaran `tries` 3, `backoff` [30, 120] y `timeout` 120 (prevalecen sobre las opciones del worker), y `retry_after` de la cola es 180. `ImportCatalogItemJob` es único por (categoría, `external_id`) durante 1 h, y una `UnexpectedValueException` o una `InvalidArgumentException` lo manda a `failed_jobs` sin reintentos.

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

## 8. `config/catalog.php`

> Resumen; el archivo completo es la referencia. Los parámetros del descubrimiento (`queue_weights`, `queue_candidates`, `queue_recency`, `onboarding_items`, `similar`, `recommendations`, `home`) viven en `config/discovery.php`. Se usa `env('X') ?: defecto` y no `env('X', defecto)`: las variables van vacías en los `.env*.example` (R9) y `env()` devuelve `''`, no el valor por defecto, cuando la variable existe vacía.

```php
return [
    'user_agent' => env('CATALOG_USER_AGENT') ?: 'KudosBot/1.0 (+https://kudos.dcerdan.es)',
    'import_limit' => (int) (env('CATALOG_IMPORT_LIMIT') ?: 50),        // ítems nuevos por categoría en cada fetch-new
    'refresh_older_than_days' => 150,
    'refresh_batch' => (int) (env('CATALOG_REFRESH_BATCH') ?: 2000),   // ítems que encola cada catalog:refresh
    'tmdb_max_age_days' => 180,
    'min_quality_for_discovery' => 40,          // por debajo, fuera de la portada y la cola
    'template_description_patterns' => ['Item importado', 'importado desde'],
    'reserved_slugs' => ['buscar', 'ranking', 'admin', /* … lista completa en config/catalog.php */],
    'http' => [                                 // macro Http::catalog()
        'timeout_seconds' => 10,
        'retry_times' => 3,                     // intentos en total; solo ante 429, 5xx o fallo de conexión
        'retry_sleep_ms' => 500,                // espera del reintento N: N × este valor
        'retry_after_max_seconds' => 10,        // tope de la espera que pide un Retry-After (429/503); las fechas se ignoran
        'max_throttle_wait_seconds' => null,    // espera máxima al RateLimiter (null = sin límite, jobs y comandos)
    ],
    'categories' => [
        'peliculas' => ['provider' => \App\Catalog\Providers\TmdbMovieProvider::class],
        'series'    => ['provider' => \App\Catalog\Providers\TmdbTvProvider::class],
        'videojuegos' => ['provider' => \App\Catalog\Providers\IgdbGameProvider::class],
        'destinos' => [                         // lista cerrada, carga manual
            'provider' => \App\Catalog\Providers\WikidataPlaceProvider::class,
            'manual_fetch_new' => true,         // catalog:fetch-new --all la omite; con --category el listado va en el proceso
            'on_demand' => false,               // sin búsqueda ni importación bajo demanda (422)
            'refresh_older_than_days' => 90,    // refresco trimestral en catalog:refresh
        ],
    ],
    'providers' => [
        'tmdb' => ['token' => env('TMDB_API_TOKEN') ?: null, 'rate_per_second' => 20, 'genres_cache_days' => 7],
        'igdb' => ['client_id' => env('IGDB_CLIENT_ID') ?: null, 'client_secret' => env('IGDB_CLIENT_SECRET') ?: null, 'rate_per_second' => 3],
        'steam' => ['max_requests' => 1, 'per_seconds' => 2],   // appdetails sin clave, 1 petición cada 2 s
        'wikimedia' => ['rate_per_minute' => 150, 'sparql_timeout_seconds' => 60, 'cache_days' => 7],   // rate_per_minute es una sola cuota (`catalog:wikimedia`) para Wikidata, Wikipedia, Commons y las descargas de fotos de Commons (HEAD y GET)
    ],
    'places' => [                               // destinos
        'min_city_population' => 300000,        // ciudades con más habitantes (P1082); estados y capitales de provincia entran siempre
        'image_width' => 1280,                  // ancho de la foto de Commons (Special:FilePath/{archivo}?width=)
    ],
    'on_demand' => [                            // importación bajo demanda desde /buscar
        'search_per_minute' => 10,              // RateLimiter 'catalog-search' (por usuario)
        'import_per_minute' => 5,               // RateLimiter 'catalog-import' (por usuario)
        'search_cache_minutes' => 10,           // caché de cada búsqueda por (categoría, texto)
        'timeout_seconds' => 5,                 // sustituye a http.timeout_seconds durante la petición
        'retry_times' => 1,                     // sustituye a http.retry_times (1 = un solo intento)
        'max_throttle_wait_seconds' => 5,       // sustituye a http.max_throttle_wait_seconds (si hace falta más, 503)
        'lock_wait_seconds' => 10,              // espera a otra importación del mismo título antes del 503
    ],
    'genre_translations' => ['igdb' => ['Role-playing (RPG)' => 'Rol', 'Shooter' => 'Disparos', /* … */]],   // lo que no está en el mapa conserva su nombre
    'platform_translations' => ['igdb' => ['PC (Microsoft Windows)' => 'PC', /* … */]],
];
```

## 9. Pruebas

Siempre con `Http::fake()` y fixtures ([../backend/testing.md](../backend/testing.md) §5). Para la verificación manual hace falta un `TMDB_API_TOKEN` real en `Backend/.env`, y **solo** lo pone el humano.

# Backend: tests

## 1. Configuración

- PostgreSQL, base de datos `testing`, en el mismo servicio `pgsql` de Sail. **Nunca SQLite**: las migraciones usan `CREATE EXTENSION`, `jsonb` y GIN.
- `phpunit.xml`:
  ```xml
  <env name="DB_CONNECTION" value="pgsql" force="true"/>
  <env name="DB_DATABASE" value="testing" force="true"/>
  <env name="CACHE_STORE" value="array"/>
  <env name="QUEUE_CONNECTION" value="sync"/>
  <env name="SESSION_DRIVER" value="array"/>
  ```
  También fija credenciales falsas del catálogo (`CATALOG_USER_AGENT`, `TMDB_API_TOKEN`, `IGDB_CLIENT_ID` e `IGDB_CLIENT_SECRET`): los tests no las repiten con `config()`, salvo para probar que faltan.
  `DB_HOST`, `DB_USERNAME` y `DB_PASSWORD` se heredan de `.env` (el servicio `pgsql` y las credenciales con las que se creó el volumen).
- Cómo crear la base de datos y ejecutar los tests: [../infra/entorno-local.md](../infra/entorno-local.md) §4.

## 2. Estructura

```
Backend/tests/
├── TestCase.php     # protección de la base de datos (§3) y Http::preventStrayRequests() (§5)
├── Concerns/        # helpers que usan dos carpetas o más (§3)
├── Feature/         # una carpeta por dominio, más Catalog/ y Media/ (arquitectura.md §1)
├── Unit/            # lógica pura: fórmulas, mapeadores, normalizadores
└── Fixtures/catalog/  # respuestas recortadas en tmdb/, wikidata/, wikipedia/, igdb/, steam/ y commons/ (las de TMDB, escritas a mano con la forma de la API)
```

En `Feature/`:
- **La carpeta** es la del dominio de `app/` al que pertenece la ruta, el comando o la clase que se prueba. Lo que no es de ninguno (seeders, sitemap, salud, métricas, protección de rutas) va en `Site/`.
- **Una clase por ruta o comando.** Los tests de la misma ruta con la misma preparación van juntos; se separan si la preparación es otra.
- **Un helper que solo usa una carpeta** va dentro de ella, y el que solo usa una clase, en la clase.
- **Los permisos** se comprueban en `Site/RouteProtectionTest`: recorre todas las rutas y exige que pidan sesión, cuenta no suspendida y, en el panel, el rol `admin`; las excepciones están en sus listas. Las demás clases no necesitan repetir el 401 y el 403 de cada ruta (quedan unas pocas peticiones reales): prueban lo que decide la *policy* (de quién es el recurso).
- **La hora de las tareas programadas**, en la tabla de `Site/ScheduleTest`, que falla si se añade una tarea y no se apunta. Las de `items:recalculate-*` van con los tests de esos comandos.

## 3. `tests/TestCase.php` (obligatorio, R3)

La protección tiene que comprobarse **antes** de que `RefreshDatabase` (o `DatabaseMigrations`, o `DatabaseTruncation`) borre la base de datos, y en un punto que ningún trait pueda tapar:

- En `setUp()` llegaría tarde: `RefreshDatabase` se ejecuta dentro de `parent::setUp()`.
- En `beforeRefreshingDatabase()` **no funciona**: en PHP, el método de un trait tiene prioridad sobre el heredado, así que el `beforeRefreshingDatabase()` vacío de `RefreshDatabase`, que usa cada test, taparía el de `TestCase` (o daría un error fatal de firma si se declara con `: void`).
- Por eso va en `setUpTraits()`, que se ejecuta con la configuración ya cargada y justo antes de los traits de base de datos.

```php
abstract class TestCase extends BaseTestCase
{
    use InteractsWithUsers;

    protected function setUpTraits()
    {
        $this->ensureTestingDatabase();

        return parent::setUpTraits();
    }

    protected function ensureTestingDatabase(): void
    {
        $database = config('database.connections.' . config('database.default') . '.database');
        if ($database !== 'testing') {
            throw new \RuntimeException("Los tests deben ejecutarse contra la base de datos 'testing', no '{$database}'.");
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }
}
```

El `setUp()` llama a `parent::setUp()` primero (donde corre `setUpTraits()`), así que no cambia el orden de la protección de la base de datos; `verify-test-db-guard.sh` lo comprueba.

`tests/Feature/Site/DatabaseProtectionTest.php` comprueba que la protección sigue funcionando. La prueba de extremo a extremo es `Backend/scripts/verify-test-db-guard.sh`: crea una base de datos señuelo, ejecuta los tests forzándola y comprueba que abortan sin tocarla. Ejecútalo siempre que cambies `TestCase.php`, `phpunit.xml` o los traits de base de datos.

**Helpers** (`tests/Concerns/InteractsWithUsers.php`, incluido en `TestCase`):
- `seedRoles()`: ejecuta `RoleSeeder` (una vez por test); las rutas de admin y algunas *policies* los necesitan. Crea los roles con el guard `web` aunque `Sanctum::actingAs()` haya cambiado el guard por defecto a `sanctum`.
- `actingAsUser(array $attrs = [])`: crea un usuario, hace `Sanctum::actingAs` y lo devuelve. No le asigna rol, igual que el registro de la app.
- `createAdmin(array $attrs = [])`: crea un usuario con el rol `admin` (siembra los roles si hace falta) sin autenticarlo.
- `actingAsAdmin(array $attrs = [])`: lo mismo, autenticado.
- `affine(User $user, User $other, int $percentage = 80)`: guarda que `$other` es afín a `$user`, solo en ese sentido, sin crear los votos.

`tests/Concerns/BrowsesAsFrontend.php` (la sesión con cookie de Sanctum, sin `actingAs`):
- `setUpFrontendSession()`: hace *stateful* `kudos.test` y guarda las sesiones en la tabla `sessions` (`phpunit.xml` usa `array`).
- `browse($method, $uri, &$jar, $data = [], $headers = [])`: petición desde el frontend con las cookies del dispositivo (`$jar`) y guarda las de sesión y "Recordarme" que devuelve. Antes y después olvida los guards, la sesión en memoria y las cookies en cola: en los tests la aplicación no se reconstruye y lo de la petición anterior seguiría autenticando.
- `loginFromFrontend($email, $remember = false)`, `recallerName()`, `sessionRowsOf($userId)` y `assertDeviceLoggedOut($jar)` (ni con todas las cookies ni solo con la de "Recordarme").

**Los demás no están en `TestCase`**; cada clase usa los que necesita:
- `CreatesItems`: `createCategory($slug, $name, $attrs)`, con el nombre y el slug explícitos, y `createItem($category, $attrs)`, un ítem activo, sin votos y con la ficha completa.
- `CreatesLists`: `addEntry($list, $item, $position, $note)` añade el ítem y actualiza `items_count`; `ListItem::factory()` no lo actualiza.
- `CreatesConversations`: `person($username)` (perfil público y «Almas gemelas» activado), `connected($user, $other)`, `as($user)` para cambiar de persona, `send(…)` y `messagesUrl($partner)`.
- `CountsQueries`: `countQueries($request)` y `countColdQueries($request)`, que antes vacía la caché. Un test de consultas constantes mide con pocos datos y con muchos, y compara.

## 4. Convenciones

- **Feature:** contra endpoints reales (`$this->postJson('/api/votes', …)`) con `RefreshDatabase`. Comprueba el estado HTTP, el JSON (`assertJsonPath`, `assertJsonStructure`) y la base de datos (`assertDatabaseHas`).
- **Unit:** solo lógica pura.
- **Nombres:** `test_<comportamiento_en_snake_case>` o `#[Test]`. Por ejemplo, `test_cambiar_un_voto_mantiene_los_medios_puntos`.
- **Factories:** cada una crea las relaciones que no se le pasan; ninguna busca filas que ya existan. Pasa siempre las que el test comprueba.
- **Estados** en lugar de repetir atributos: `Vote::factory()` tiene `rated(8.5)`, `want()`, `notInterested()` y `unrated($type)`; `User::factory()`, `publicProfile([...])`; `UserList::factory()`, `public()` y `editorial()`. Un voto sin nota se crea siempre con su estado, nunca con `'score' => null`.
- **Tiempo:** `$this->travelTo(...)` o `Carbon::setTestNow`.
- **Caché:** `Cache::flush()` al probar `NextCategoryItemService`. El azar de la cola usa `mt_rand()`: para un orden reproducible, `mt_srand(semilla)` **después** de crear los datos (Faker también consume `mt_rand`) y `mt_srand()` al terminar para no dejar la semilla fijada.

## 5. APIs externas: siempre falseadas (R4)

```php
// Http::preventStrayRequests() ya lo activa tests/TestCase.php.
Http::fake([
    'api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json')),
    'www.wikidata.org/*'              => Http::response($this->fixture('catalog/wikidata/Q83495.json')),
    'es.wikipedia.org/*'              => Http::response($this->fixture('catalog/wikipedia/matrix-summary.json')),
    'image.tmdb.org/*'                => fn () => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']),
]);
```

`fakePng()` es de `Tests\Concerns\FakesRemoteImages`. Si el job descarga varias imágenes, la respuesta va en un *closure*: el cuerpo en streaming de una respuesta reutilizada ya estaría consumido en la segunda descarga.

- **Protección global:** `tests/TestCase.php::setUp()` activa `Http::preventStrayRequests()` para toda clase que extienda `Tests\TestCase`; cada test solo declara sus `Http::fake()`. Las clases no la repiten en su `setUp()`. Los tests `Unit` que extienden `PHPUnit\Framework\TestCase` no arrancan la app ni pueden usar `Http` (si lo necesitan, que extiendan `Tests\TestCase`). `tests/Feature/Site/StrayRequestsTest.php` comprueba la protección.
- **Fixtures:** capturadas una vez a mano con `curl` y recortadas. **Sin tokens**, ni en las URLs ni en el contenido. `Tests\Concerns\LoadsFixtures::fixture('catalog/tmdb/…')` devuelve el JSON decodificado.
- **Fuentes del catálogo:** `Tests\Concerns\FakesCatalogSources` tiene las respuestas simuladas del token de Twitch (`twitchToken()`), de Wikidata (`wikidataSearches()`, `wikidataEntities()` y `sparql()`), y `countRequests($urlPart)` y `assertLogged($message, …)`.
- **Casos de error en cada proveedor:** 404, 429, campo vacío (por ejemplo, sinopsis es-ES vacía) y *timeout*.
- **Reintentos y límites:** los clientes de `app/Catalog/Clients` reintentan con esperas y limitan con `RateLimiter`; en sus tests usa `Sleep::fake()` (o `Sleep::fake(syncWithCarbon: true)` con `freezeTime()` para probar el límite) y `Http::sequence()` para encadenar 429/5xx.
- **Imágenes:** `Storage::fake('public')` y `Storage::fake('local')`.
- **Imágenes con demasiados píxeles:** `FakesRemoteImages::fakeFlatPng(8000, 8000)` escribe a mano un PNG plano de 64 MP que pesa unos KB, sin pedirle a GD la memoria que costaría crearlo.
- **DNS:** `RemoteImageDownloader` resuelve el host con `App\Services\Media\DnsHostResolver` (`gethostbyname()`); en los tests, `FakesRemoteImages::fakeHostResolver()`. Si no, los tests dependen de la red.

## 6. Cobertura mínima por área

| Área | Cubierto |
|---|---|
| Votos y ranking | Emitir, cambiar y borrar voto con medias exactas con medios puntos; duplicado; `skip`; kudos del primer voto e idempotencia; tope diario; ranking bayesiano; cola sin baja calidad; búsqueda global; `kudos:audit-consistency` limpio |
| Importar valoraciones | Archivos de IMDb, Letterboxd (CSV y ZIP) y genéricos (idioma, separador, codificación); corruptos, grandes y con fórmulas; títulos encontrados y dudosos; solo su dueño; una en curso y cinco al día; no cambia un voto ni da kudos; confirmar dos veces; caducidad. Con una cuenta de TMDB simulada: permiso aceptado, rechazado, caducado o de otra persona; varias páginas; pendientes a la wishlist; 429; el permiso se retira siempre y no se ve en la cola |
| Catálogo | Importar de TMDB (ficha es-ES, `item_sources`, reimportar sin duplicar); cadena de la descripción; `quality_score`; refresco (`last_synced_at`; un 404 desactiva); búsqueda e importación bajo demanda (autorización y *throttle*) |
| Descubrimiento | `want`/`not_interested`; normalización de `skip`; de `want` a valoración (kudos una sola vez); *wishlist*; cola ponderada; similares; lo que gusta a las personas afines (mínimo de personas, bloqueos y suspensiones, orden); listas editoriales en la portada; métricas de uso (`kudos:metrics`), también las sociales |
| Afinidad | Porcentajes calculados a mano; mínimo por categoría; *wishlist*; coincidencias y desacuerdos; una sola consulta; enlace de comparación (sin sesión, con sesión, propio, anulado, cuenta baneada) sin datos privados; personas afines (el mismo porcentaje que la comparación, recálculo parcial, límite, suspensión y borrado, un fallo conserva lo anterior). «Almas gemelas»: privacidad de la respuesta, bloqueos sin huecos ni totales que los delaten, grupos de edad (13, 14, 17, 18 y el día del cumpleaños), un solo cambio de grupo, descartes y consultas constantes. Conexiones: mutua, sin decir que alguien se ha interesado, retirar, romper, bloquear, grupos de edad, suspensión, desactivar, límite diario, exportación y borrado de la cuenta |
| Chat | Permisos (tercera persona, administración, ruptura, bloqueo, suspensión, desactivar, cambio de grupo) con el mismo 404; con una cuenta borrada, conversación de solo lectura sin datos de quien se fue, que no reaparece si ya no se veía y se borra con la segunda cuenta; envío repetido; límites por minuto y por día; páginas y sondeo con consultas constantes; el texto no llega a los logs; reportes con su copia, purgas a los 30 días y a los 12 meses, exportación y borrado de la cuenta. Recomendar un título, con los mismos permisos, y qué pasa si la ficha se retira |
| «Qué vemos juntos» | Nada de lo que solo está en una *wishlist*, en los dos sentidos; relleno sin nada votado por ninguna; la misma respuesta falte el ajuste de quien falte; 404 al romper, bloquear o desactivar «Almas gemelas», y para una tercera persona |
| «Qué opinan los tuyos» | Media calculada a mano y redondeada de 5 en 5; con cuatro personas no sale; sin nombres ni recuento; no cuenta a bloqueadas, suspendidas ni a quien sale con su nombre; la nota de una conexión, solo con su ajuste activado y hasta que se rompe |
| ADN cultural | Cada apartado con medias calculadas a mano y sus mínimos; un género con un solo título no sale; títulos ocultos; caché que se renueva al votar; consultas constantes; el perfil público solo lo enseña si es público y su dueño lo activa |
| Comunidad | CRUD de listas y visibilidad (privada → 404); reseñas y respuestas (un nivel); reportes y su resolución con aviso; borrado de cuenta (cascada y anonimización); notificaciones |
| Videojuegos y destinos | Mapeador de IGDB y descripción de Steam (español primero, inglés solo como último recurso, una petición por juego); destinos en Wikidata; licencia de las imágenes de Commons |
| API heredada | Caracterización: login y logout, baneos y sesiones, propuestas y su revisión, recompensa diaria, edición y moderación de comentarios, alta y borrado de ítems y su edición desde el panel; consultas constantes en los listados (portada, ítems y comentarios) y `per_page` del ranking; visibilidad de ítems de categorías inactivas, sesión opcional con token real y con la cookie de sesión; login, logout, "Recordarme" y cada forma de cerrar todas las sesiones con la cookie de Sanctum (`SessionLoginTest`, `SessionRevocationTest`), `can_*` según las policies, voto de un ítem borrado, posición de la cabecera con empates y policies del panel |

## 7. CI (GitHub Actions)

`.github/workflows/tests.yml` se ejecuta en cada `pull_request`, en cada `push` a `main` y a `rediseno-fase-0`, y a mano desde la pestaña Actions (`workflow_dispatch`). Las ramas de tarea no lo lanzan en el `push`, porque ya lo hace su PR (guía §4.1). Tiene cuatro jobs:

- **`backend`:**
  - Servicio `postgres:18-alpine` con la base de datos `testing` (usuario `sail` y contraseña `password`, solo del CI).
  - PHP 8.5 y las dependencias, con la acción `.github/actions/preparar-php` (también en `e2e` y en `docs.yml`).
  - `DB_HOST=127.0.0.1`, `DB_USERNAME` y `DB_PASSWORD` van en el `env` del job y pisan los de `.env` (en local salen de `.env`, ver §1).
  - Sin Redis: `phpunit.xml` pone caché y sesión en array.
  - Ejecuta `vendor/bin/pint --test` justo después de `composer install`: el CI falla si algún PHP de `Backend/` no sigue el formato de Pint (configuración por defecto). En local se arregla con `sail pint --dirty` (solo los archivos tocados).
  - Comprueba que todas las migraciones se pueden deshacer: `php artisan migrate:fresh`, `migrate:rollback` y `migrate`, en este orden y con `DB_DATABASE=testing` y `CACHE_STORE=array` en el `env` del paso (el `.env` sale de `.env.example` y apunta a `kudos_db` y a Redis, que no existen en el job; la migración de `spatie/laravel-permission` limpia la caché). Va antes de los tests y sirve para que todo `down()` funcione (R5). En local: `docker compose exec -T -e DB_DATABASE=testing kudos-app php artisan migrate:fresh` (y `migrate:rollback`, `migrate`).
  - Ejecuta `php artisan test`.
- **`e2e`:** los tests de Playwright de los flujos críticos contra la API servida con `Backend/scripts/e2e-api.sh` y la base de datos `kudos_e2e`, sembrada con `E2eSeeder`. Detalle en [../frontend/e2e.md](../frontend/e2e.md).
- **`scripts`:** `shellcheck` de `deploy.sh`, `deploy/` y `Frontend/scripts/`, y todos los tests `*.bash` de `deploy/tests/` y `Frontend/scripts/tests/`: uno nuevo se ejecuta sin tocar el workflow.
- **`frontend`:** Node 22, pnpm (la versión de `packageManager` en `Frontend/package.json`) y las dependencias, con la acción `.github/actions/preparar-node`; `pnpm lint`, `pnpm build`, `pnpm check:classes` (las clases de Tailwind de `src/` existen en el CSS compilado) y `pnpm test` (tests de Node de `tests/`).

Sin secretos. La protección de `tests/TestCase.php` (§3) también actúa en CI.

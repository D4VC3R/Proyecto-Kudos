# Backend: tests

## 1. Configuración

- PostgreSQL, base de datos `testing`, en el mismo servicio `pgsql` de Sail. **Nunca SQLite**: las migraciones usan `CREATE EXTENSION`, `jsonb` y GIN.
- `phpunit.xml` fuerza esa base de datos, pone la caché y la sesión en `array` y la cola en `sync`, y da credenciales falsas del catálogo: los tests no las repiten con `config()`, salvo para probar que faltan. El servidor y las credenciales de la base de datos salen de `.env`.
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

`RefreshDatabase` borra la base de datos, así que `TestCase` comprueba **antes** que es `testing` y, si no, aborta. **La comprobación va en `setUpTraits()` y no se mueve de ahí:** en `setUp()` llegaría tarde, y en `beforeRefreshingDatabase()` la taparía el método del trait que usa cada test.

`Site/DatabaseProtectionTest` lo vigila. Si cambias `TestCase.php`, `phpunit.xml` o los traits de base de datos, ejecuta además `Backend/scripts/verify-test-db-guard.sh`, que lanza los tests contra una base de datos señuelo y comprueba que no la tocan.

**Helpers** (`tests/Concerns/`; cada método está explicado en su trait). `InteractsWithUsers` ya va en `TestCase`; los demás los declara la clase que los necesita:

| Trait | Para |
|---|---|
| `InteractsWithUsers` | Usuarios y administradores, autenticados o no, roles y personas afines |
| `BrowsesAsFrontend` | La sesión real con cookie, sin `actingAs`, con las cookies de cada dispositivo |
| `CreatesItems` | Categorías e ítems activos con la ficha completa |
| `CreatesLists` | Añadir un ítem a una lista con su contador, que `ListItem::factory()` no actualiza |
| `CreatesConversations` | Personas conectadas y sus mensajes |
| `CountsQueries` | Contar consultas. Un test de consultas constantes mide con pocos datos y con muchos, y compara |
| `LoadsFixtures`, `FakesCatalogSources`, `FakesRemoteImages` | APIs externas e imágenes (§5) |

## 4. Convenciones

- **Feature:** contra endpoints reales (`$this->postJson('/api/votes', …)`) con `RefreshDatabase`. Comprueba el estado HTTP, el JSON (`assertJsonPath`, `assertJsonStructure`) y la base de datos (`assertDatabaseHas`).
- **Unit:** solo lógica pura.
- **Nombres:** `test_<comportamiento_en_snake_case>` o `#[Test]`. Por ejemplo, `test_al_votar_y_al_cambiar_el_voto_se_guarda_la_nota`.
- **Factories:** cada una crea las relaciones que no se le pasan; ninguna busca filas que ya existan. Pasa siempre las que el test comprueba.
- **Estados** en lugar de repetir atributos: `Vote::factory()` tiene `rated(85)`, `want()`, `notInterested()` y `unrated($type)`; `User::factory()`, `publicProfile([...])`; `UserList::factory()`, `public()` y `editorial()`. Un voto sin nota se crea siempre con su estado, nunca con `'rating' => null`.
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
| Votos y ranking | Emitir, cambiar y borrar voto con medias exactas con medios puntos; duplicado; kudos del primer voto e idempotencia; sin tope diario y con límite de ritmo; cada recompensa, una sola vez aunque lleguen dos peticiones a la vez; ranking bayesiano; la posición propia y los kudos que faltan para la anterior, según qué cuenta sea más antigua; cola sin baja calidad; búsqueda global; `kudos:audit-consistency` limpio |
| Curiosidades del ranking | Cada curiosidad de usuarios y de categoría; perfiles privados, suspendidos y ocultados con la caché llena; bloqueos en los dos sentidos; mínimos, periodos, importados y empates; las que no tienen datos no salen; consultas constantes |
| «Tus kudos» | Solo los propios y paginados; motivo de cada recompensa; sin enlace a títulos, listas o personas que ya no se pueden ver; lo gastado de cada recompensa y el siguiente hito |
| Importar valoraciones | Archivos de IMDb, Letterboxd (CSV y ZIP) y genéricos (idioma, separador, codificación); corruptos, grandes y con fórmulas; títulos encontrados y dudosos; lista filtrada y lo desmarcado, que no se importa ni crea títulos; solo su dueño; una en curso y cinco al día; no cambia un voto ni da kudos por él, solo los de la primera importación; confirmar dos veces; caducidad. Con una cuenta de TMDB simulada: permiso aceptado, rechazado, caducado o de otra persona; varias páginas; pendientes a la wishlist; 429; el permiso se retira siempre y no se ve en la cola |
| Catálogo | Importar de TMDB (ficha es-ES, `item_sources`, reimportar sin duplicar); cadena de la descripción; `quality_score`; refresco (`last_synced_at`; un 404 desactiva); personas (reparto, mínimo de títulos, respaldo de la biografía, refresco, purga y consultas constantes); dónde verla (España, refresco y 404); búsqueda e importación bajo demanda (autorización y *throttle*) |
| Descubrimiento | `want`/`not_interested`; de `want` a valoración (kudos una sola vez); *wishlist*; cola ponderada; similares; lo que gusta a las personas afines (mínimo de personas, bloqueos y suspensiones, orden); listas editoriales en la portada; métricas de uso (`kudos:metrics`), también las sociales |
| Afinidad | Porcentajes calculados a mano; mínimo por categoría; *wishlist*; coincidencias y desacuerdos; una sola consulta; enlace de comparación (sin sesión, con sesión, propio, anulado, cuenta suspendida) sin datos privados; personas afines (el mismo porcentaje que la comparación, recálculo parcial, límite, suspensión y borrado, un fallo conserva lo anterior). «Almas gemelas»: privacidad de la respuesta, bloqueos sin huecos ni totales que los delaten, grupos de edad (13, 14, 17, 18 y el día del cumpleaños), un solo cambio de grupo, descartes y consultas constantes. Conexiones: mutua, sin decir que alguien se ha interesado, retirar, romper, bloquear, grupos de edad, suspensión, desactivar, límite diario, exportación y borrado de la cuenta |
| Chat | Permisos (tercera persona, administración, ruptura, bloqueo, suspensión, desactivar, cambio de grupo) con el mismo 404; con una cuenta borrada, conversación de solo lectura sin datos de quien se fue, que no reaparece si ya no se veía y se borra con la segunda cuenta; envío repetido; límites por minuto y por día; páginas y sondeo con consultas constantes; el texto no llega a los logs; reportes con su copia, purgas a los 30 días y a los 12 meses, exportación y borrado de la cuenta. Recomendar un título, con los mismos permisos, y qué pasa si la ficha se retira |
| «Qué vemos juntos» | Nada de lo que solo está en una *wishlist*, en los dos sentidos; relleno sin nada votado por ninguna; la misma respuesta falte el ajuste de quien falte; 404 al romper, bloquear o desactivar «Almas gemelas», y para una tercera persona |
| «Qué opinan los tuyos» | Media calculada a mano y redondeada de 5 en 5; con cuatro personas no sale; sin nombres ni recuento; no cuenta a bloqueadas, suspendidas ni a quien sale con su nombre; la nota de una conexión, solo con su ajuste activado y hasta que se rompe |
| ADN cultural | Cada apartado con medias calculadas a mano y sus mínimos; un género, una persona o un estudio con un solo título no sale; el ADN de cada categoría con su mínimo; popularidad por categoría, joya oculta y arquetipos; títulos ocultos; caché que se renueva al votar; consultas constantes; el perfil público solo lo enseña si es público y su dueño lo activa, y sin lo que es solo para él |
| Estadísticas | Notas por tramos, actividad por mes con lo importado aparte, tiempo con los títulos sin el dato, los 100 mejores y récords, calculados a mano; cuenta vacía; títulos ocultos; consultas constantes; solo las ve su dueño |
| Comunidad | CRUD de listas y visibilidad (privada → 404); reseñas y respuestas (un nivel); reportes y su resolución con aviso; borrado de cuenta (cascada y anonimización); notificaciones |
| Avisos *push* | Alta y baja repetidas, cambio de cuenta y máximo de dispositivos; direcciones que no son de un servicio *push*; sin claves no se ofrecen; cada tipo con su preferencia; de un mensaje, de quién es y nunca su texto, una vez aunque lleguen varios, y nada si está leído, borrado o hay bloqueo; envío cifrado, suscripción caducada, reintento y fallo sin consecuencias; cierre de sesión y exportación. Las claves se generan en el test |
| Videojuegos y destinos | Mapeador de IGDB y descripción de Steam (español primero, inglés solo como último recurso, una petición por juego); destinos en Wikidata y su clima; licencia de las imágenes de Commons |
| Relaciones entre ítems | Los dos sentidos, la saga, el ítem que llega después, los ocultos y las consultas constantes; en la sincronización, los lotes, el borrado de las que ya no están, las excluidas y el fallo de un lote |
| API heredada | Caracterización: login y logout, suspensiones y sesiones, propuestas y su revisión, recompensa diaria, edición y moderación de comentarios, alta y borrado de ítems y su edición desde el panel; consultas constantes en los listados (portada, ítems y comentarios) y `per_page` del ranking; visibilidad de ítems de categorías inactivas, sesión opcional con la cookie de sesión y un token Bearer que no autentica; login, logout, "Recordarme" y cada forma de cerrar todas las sesiones con la cookie de Sanctum, también con peticiones a medias (`SessionLoginTest`, `SessionRevocationTest`), `can_*` según las policies, voto de un ítem borrado, posición de la cabecera con empates y policies del panel |

## 7. CI (GitHub Actions)

`.github/workflows/tests.yml` se ejecuta en cada `pull_request`, en cada `push` a `main` y a mano. El `push` a una rama de tarea no lo lanza, porque ya lo hace su PR. No usa secretos. Sus jobs:

- **`backend`:** formato con Pint, migraciones y tests. Antes de los tests aplica todas las migraciones, las deshace y las vuelve a aplicar, para que todo `down()` funcione (R5). Para probarlo en local, siempre sobre `testing`: `docker compose exec -T -e DB_DATABASE=testing kudos-app php artisan migrate:fresh` (y lo mismo con `migrate:rollback` y `migrate`).
- **`frontend`:** `pnpm lint`, `build`, `check:classes` (las clases de Tailwind de `src/` existen en el CSS compilado) y `test`.
- **`e2e`:** Playwright contra la API real ([../frontend/e2e.md](../frontend/e2e.md)).
- **`scripts`:** `shellcheck` y todos los `*.bash` de `deploy/tests/` y `Frontend/scripts/tests/`: uno nuevo se ejecuta sin tocar el workflow.

`.github/workflows/audit.yml` pasa `composer audit` por `composer.lock` cada lunes. Si una dependencia tiene un aviso de seguridad o está abandonada, termina en rojo y GitHub avisa por correo.

# Backend: arquitectura

Decisiones, reglas y trampas de la API. No es un inventario: qué campos acepta un endpoint, qué devuelve un Resource o qué hace una Action se lee en el código, en sus comentarios y en la especificación OpenAPI (`/docs/api` en local). Las rutas son relativas a `Backend/`.

**Stack:** Laravel 13, PHP 8.5, PostgreSQL 18, Redis, Sanctum 4 (sesión con cookie, [ADR 0007](../adr/0007-cookie-sanctum.md)), spatie/laravel-permission, intervention/image y PHPUnit. Las versiones, en `composer.json`.

## 1. Capas

Las capas, los dominios y el camino de una petición están en [../arquitectura.md](../arquitectura.md). Aquí, las reglas.

### Dónde va cada archivo

- Un Request, Resource, Action o Service nuevo va al dominio del controlador que lo usa; si lo usan varios, al del dato que maneja.
- Lo que va tras el middleware `admin` es de `Admin`, también los controladores, los Requests y las Actions de categorías, ítems, comentarios y propuestas. Las peticiones de las listas editoriales se quedan en `Lists`, junto a las de las listas propias, con las que comparten reglas.
- Un dominio solo tiene carpeta en una capa si tiene archivos en ella, y no se añaden más niveles. Un trait que usen varios dominios va en `Concerns/`, dentro de su capa.
- `Models`, `Notifications` y `Jobs` no se dividen por dominio: la cola guarda el nombre de la clase de los jobs y de los modelos que llevan, así que moverlas haría fallar lo que esté encolado. La base de datos guarda nombres cortos ([base-de-datos.md](base-de-datos.md) §1). `Data`, `Policies`, `Console` y `Support` tampoco.
- Un Resource que envuelve un modelo lo declara con `@mixin Modelo`: Scramble solo lo deduce del nombre si el Resource no está en una subcarpeta, y sin él la especificación OpenAPI pierde los tipos.
- En `tests/Feature`, el dominio es el de la ruta o la clase que se prueba. `Site` reúne además lo transversal (errores, documentación, rendimiento, *seeders* y protecciones), y `Catalog/` y `Media/` siguen a `app/Catalog/` y `app/Services/Media/`. `tests/Unit` repite la ruta de `app/`.

### Reglas comunes

- ***Middleware*:** `auth:sanctum`, `not_banned`, `admin`, `guest` y `auth.optional` (sesión opcional en las rutas públicas). `routes/api.php` pone el de cada grupo de `routes/api/`.
- **Errores** (`bootstrap/app.php`): `{"error": {"code", "message", "details?"}}`. Todos se construyen con `App\Support\ApiError`. Los códigos están en [api.md](api.md) §2 y en el propio *handler*.
- **Permisos:** van en la ruta, con `->can('acción', 'modelo')` y la *policy*. `authorize()` queda para lo que depende del cuerpo de la petición. Un permiso que responde 404 en lugar de 403 lo decide la *policy*, con `Response::denyAsNotFound()`.
- **Lo que no debe saberse que existe da 404, no 403:** un perfil o una lista privados y un ítem de una categoría inactiva (también al listar sus comentarios, comentarlo o votarlo) responden igual que uno inexistente. También una persona sin ficha. Un ítem inactivo de una categoría activa da 403.
- **Limitadores:** con nombre, en `AppServiceProvider::configureRateLimiting()`, y su valor en `config/kudos.php`. Los llevan la autenticación, el código de recuperación, la exportación y el borrado de la cuenta, los reportes, la subida de imágenes, las importaciones de valoraciones, «Conectar», los mensajes, los dispositivos con avisos *push*, los votos y la búsqueda e importación del catálogo.
- **Idioma:** español por defecto, con las traducciones en `lang/es/`. `messages()` solo lleva los textos que dicen algo propio; para los genéricos basta el nombre del campo en `attributes` de `lang/es/validation.php`.
- **Sesión:** la API solo acepta la cookie de sesión, no tokens Bearer. Para cerrar sesiones se usa `User::revokeAllSessions()`, que también rota `remember_token` y da de baja los dispositivos con avisos *push*; borrar solo las filas de `sessions` dejaría viva la cookie de «Recordarme». Las peticiones a medias no reabren una sesión cerrada: lo garantizan `Support/DatabaseSessionHandler` y el *middleware* `AuthenticateSession` ([ADR 0007](../adr/0007-cookie-sanctum.md#reglas-que-quedan)).
- **Registro sin correo:** se pide nombre de usuario y contraseña. El freno a las altas masivas es el límite `registrations`: cuentas creadas por IP y día (`KUDOS_REGISTRATIONS_PER_DAY`).
- **Inicio de sesión:** `username` admite el nombre de usuario o, si lleva `@`, el correo. La respuesta no revela si la cuenta existe, tampoco por el tiempo: si no existe, se calcula igualmente un hash (listener de `Failed` en `AppServiceProvider`).
- **Correo:** dato opcional del perfil, que solo ven su dueño y la administración; la aplicación no envía ninguno. Se guarda en minúsculas. Cambiarlo, como cambiar el nombre de usuario, pide la contraseña actual, porque los dos sirven para iniciar sesión.
- **Recuperación de la cuenta:** con un código, sin correo. Se entrega una sola vez, al registrarse, al recuperar la cuenta o al pedir otro desde el perfil con la contraseña, y cada uno invalida el anterior. Después, la API solo dice si la cuenta lo tiene (`has_recovery_code`).
  - Se guarda con SHA-256, no con bcrypt: es aleatorio, de unos 99 bits, y no se puede adivinar probando como una contraseña.
  - `POST /recover` da el mismo error si la cuenta no existe, si no tiene código o si es incorrecto. Los 5 intentos por hora de cada nombre de usuario cuentan exista o no la cuenta. A cambio, un tercero puede bloquear la recuperación de una cuenta durante esa hora, pero no el inicio de sesión.
  - Cierra todas las sesiones y no abre ninguna: una cuenta suspendida sigue sin poder entrar.

## 2. Reglas por dominio

En [dominios.md](dominios.md).

## 3. Trampas conocidas

| Problema | Cómo se trata |
|---|---|
| `$table->enum()` en PostgreSQL crea un `varchar` + CHECK (`votes_type_check`) | Para añadir valores se borra y se recrea la restricción con SQL (`extend_votes_type_check`) |
| SQLite no puede ejecutar las migraciones, que usan SQL de PostgreSQL | Los tests van contra la base `testing` (R3) |
| La búsqueda de ítems y de personas compara `search_text`, no los títulos ni los nombres: sin tildes ni signos y con los números en cifras | Lo que escriba `name` u `original_title` sin pasar por el modelo escribe también `search_text`, o llama después a `fillMissingSearchText()` (`HasSearchText`). Si cambia la normalización de `SearchText`, una migración vacía la columna y la rellena otra vez |
| La búsqueda depende de un índice GIN trigram por columna | Un campo de búsqueda nuevo necesita su índice. Para tolerar tildes y erratas y ordenar por exactitud, una columna escrita con `SearchText::index()` y `TextMatch`, que cuenta con el umbral de `<<%` que fija la conexión (`server_options`); si basta con `ilike '%…%'`, el texto se escapa con `Like::contains()` |
| La columna `attributes` de `items` choca con `Model::$attributes` | Dentro del modelo se lee con `getAttribute('attributes')` |
| El operador `?|` de jsonb choca con los parámetros de PDO | `jsonb_exists_any` |
| `DatabaseSeeder` usa `WithoutModelEvents`: los hooks de `Item` no se ejecutan al sembrar | Los seeders no crean ítems. Uno que lo haga calcula `slug`, `quality_score`, `bayes_score` y `search_text` por su cuenta, como `VolumeSeeder` |
| La caché no deserializa objetos (`serializable_classes => false`): se leen como `__PHP_Incomplete_Class` | Se cachean solo arrays, cadenas y números; IDs en vez de modelos. Lo comprueba `CacheSerializationTest` |
| Filtrar por el slug de la categoría con `whereHas` impide usar los índices que empiezan por `category_id` | El slug se resuelve antes a su id |
| Scramble (OpenAPI) no entiende los `respond*` del controlador base ni el formato de error | Lo resuelven `RespondHelpersReturnType` y `KudosErrorResponses`, en `app/OpenApi/`: si cambia un *helper* o el formato, se cambian también. `config/scramble.php` no puede usar clases del paquete, que no existe en producción |

## 4. Patrones

- **Escritura sobre un ítem:** dentro de `DB::transaction`, con `Item::lockForUpdate()` como **primera** consulta y transacciones cortas. Insertar antes una fila que lo referencie (como `votes`) toma un `KEY SHARE` sobre él, y dos escrituras simultáneas se bloquearían entre sí.
- **Kudos:** siempre a través de `KudosService`, nunca escribiendo `users.total_kudos`. Cada recompensa nueva necesita su constante `REASON_*` en `KudosTransaction` y un `action_key` determinista.
- **Configuración:** Laravel mezcla sus valores por defecto con `config/`, así que ahí solo va lo que Kudos cambia. La mezcla llega hasta el nombre de cada conexión, disco, canal o *guard*: el que se redefine se escribe entero, y `database.redis` no se mezcla. Se lee con `config('clave')`, sin segundo argumento: el valor por defecto está en el archivo, no en cada uso.
- **Comandos:** clases en `app/Console/Commands/`. En `routes/console.php` va el horario y, como `Schedule::call`, las purgas que son una sola consulta.
- **Tareas programadas:** en `routes/console.php`, con `withoutOverlapping()`. Se ejecutan en el contenedor `scheduler` (128M): **solo encolan**, el trabajo pesado va en jobs ([../infra/produccion.md](../infra/produccion.md) §2). La excepción son las purgas con `DELETE` directos.
- **Carga ansiosa:** `Model::preventLazyLoading()` está activo fuera de producción. Toda relación que lea un Resource en un listado va en `with()` con las columnas mínimas, y los recuentos con `withCount`/`loadCount`, nunca en un *accessor*.
- **Contrato JSON:** si cambia la columna que hay detrás de un campo, el Resource sigue devolviendo los mismos campos (R7).

# Auditoría del backend

Diagnóstico del backend (`Backend/`) hecho el 11 de diciembre de 2026 sobre `main` (`2ef45dd`). No cambia código: de aquí salen las issues de la etapa 2 (§7).

- **Stack auditado:** Laravel 12.74.0 sobre PHP 8.5.12, Sanctum 4.3.2 (tokens personales), spatie/laravel-permission 7.4.1, intervention/image 3.11.8, PHPUnit 11.5.55, PostgreSQL 18 y Redis 8.10.
- **Fuentes:** `composer outdated --direct`, `composer why-not` y `composer require … --dry-run -W` ejecutados dentro de Sail (no se ha cambiado `composer.json` ni `composer.lock`); la guía de actualización y la política de soporte de la rama `13.x` de `laravel/docs`; el código de `vendor/` (Laravel 12.74, Sanctum 4.3.2) y, para Laravel 13, el de la rama `13.x` de `laravel/framework`; los índices reales de la base de datos `testing` después de `migrate:fresh`.
- **Fuera de alcance:** la memoria y el crecimiento en producción (tienen su propia issue) y el rendimiento medido. Aquí solo se señala lo que se ve en el código y en el esquema.

## Índice

1. [Resumen](#1-resumen)
2. [Actualización a Laravel 13](#2-actualización-a-laravel-13)
3. [Autenticación](#3-autenticación)
4. [Patrones heredados](#4-patrones-heredados)
5. [Documentación de la API](#5-documentación-de-la-api)
6. [Lo que ya está bien](#6-lo-que-ya-está-bien)
7. [Issues propuestas para la etapa 2](#7-issues-propuestas-para-la-etapa-2)

Las rutas son relativas a `Backend/` salvo que se diga otra cosa.

**Escala de esfuerzo:** S, menos de medio día; M, uno o dos días; L, más de dos días o con un despliegue coordinado entre el frontend y la API.

## 1. Resumen

- **Laravel 12 se queda sin parches de seguridad el 24 de febrero de 2027.** Los arreglos de errores terminaron el 13 de agosto de 2026. Laravel 13 (13.46.0) tiene parches de seguridad hasta el 17 de marzo de 2028 y admite PHP 8.3–8.5. Lo único que bloquea la actualización es `laravel/tinker` 2.x; de los cambios incompatibles de la guía, ninguno obliga a cambiar código de Kudos.
- **El token de sesión vive en `localStorage` y caduca a las 24 h, cuente o no la actividad.** Como el frontend (`kudos.dcerdan.es`) y la API (`api.kudos.dcerdan.es`) son el mismo *site*, la autenticación SPA de Sanctum con cookie `httpOnly` y `SameSite=Lax` funciona sin `SameSite=None`. Da sesiones largas con "recordarme" y saca el secreto del alcance de un XSS. A cambio, exige CSRF, CORS con credenciales y un despliegue coordinado: cambia la ADR 0006 y lo tiene que decidir el humano.
- **Cada petición autenticada escribe en la base de datos.** Sanctum actualiza `personal_access_tokens.last_used_at` en cada petición, y Kudos nunca lee esa columna. Se apaga con una línea de configuración.
- **Patrones heredados pocos y localizados.** No hay `env()` fuera de `config/` ni clases muertas. Quedan dos controladores de contraseña que validan en línea, un registro con la transacción en el controlador, cuatro métodos que no llama nadie y varias claves foráneas sin índice.
- **La documentación publicada no describe la API.** phpDocumentor genera una referencia de clases PHP; el contrato HTTP se mantiene a mano en `docs/api-contract.md`. Una especificación OpenAPI generada desde las rutas, los Form Requests y los Resources (Scramble) sí lo haría, pero hay que comprobar que entiende los *helpers* de respuesta de Kudos.

## 2. Actualización a Laravel 13

### 2.1 Dependencias

Versiones de Packagist del 11 de diciembre de 2026 (`composer outdated --direct`). La columna "¿Bloquea?" sale de `composer why-not laravel/framework ^13.0` y de las restricciones que declara cada paquete en `composer.lock`.

| Paquete | Instalada | Restricción en `composer.json` | Última | ¿Bloquea Laravel 13? |
|---|---|---|---|---|
| `laravel/framework` | 12.74.0 | `^12.0` (`composer.json:12`) | 13.46.0 | — |
| `laravel/tinker` | 2.11.1 | `^2.10.1` (`composer.json:14`) | 3.2.0 | **Sí**: la 2.11.1 exige `illuminate/console`, `contracts` y `support` hasta `^12.0`. Hay que pasar a `^3.0` |
| `phpunit/phpunit` | 11.5.55 | `^11.5.3` (`composer.json:23`) | 13.5.2 | No: la prueba en seco con PHPUnit 11 resuelve. La guía de Laravel 13 recomienda `^12.0`, que también resuelve (12.5.48) |
| `laravel/sanctum` | 4.3.2 | `^4.0` | 4.5.0 | No: la 4.3.2 ya declara `illuminate/*` `^11.0\|^12.0\|^13.0` |
| `spatie/laravel-permission` | 7.4.1 | `^7.2` (`composer.json:15`) | 8.6.1 | No: la 7.4.1 declara `illuminate/*` `^12.0\|^13.0`. La 8 es otra mayor, fuera de este plan |
| `laravel/pail`, `laravel/sail` | 1.2.6, 1.60.0 | `^1.2.2`, `^1.41` | 1.3.0, 1.72.0 | No: ambas declaran `^13.0` |
| `nunomaduro/collision` | 8.9.4 | `^8.6` | 8.9.6 | No: solo exige PHP `^8.2.0` |
| `intervention/image` | 3.11.8 | `^3.0` (`composer.json:11`) | 4.4.3 | No: no depende de Laravel. La 4 es otra mayor, fuera de este plan |

**Prueba en seco.** `composer require "laravel/framework:^13.0" "laravel/tinker:^3.0" --dry-run -W` resuelve. Además de Laravel y Tinker, actualiza los componentes de Symfony de la 7.4 a la 8.2, Guzzle de la 7.17 a la 8.7 (`guzzlehttp/psr7` 2 → 3 y `promises` 2 → 3) y `brick/math` de la 0.14 a la 1.0. Laravel 13 admite Guzzle `^7.8.2 || ^8.0`, y añadir `"guzzlehttp/guzzle:^7.8.2"` y `"phpunit/phpunit:^12.0"` a la misma orden también resuelve (Guzzle 7.18.0, PHPUnit 12.5.48). Así se puede subir de mayor Laravel sin subir también Guzzle.

**PHP.** Laravel 13 exige PHP `^8.3`. Kudos ya está en 8.5: `composer.json:9` (`^8.5`) y `:81` (`platform.php` 8.5.12), la imagen `sail-8.5/app`, el `Dockerfile` (`php:${PHP_VERSION}-fpm-alpine…`) y el CI (`.github/workflows/tests.yml:57`, `php-version: '8.5'`).

### 2.2 Cambios incompatibles y su efecto en Kudos

Sacados de la guía de actualización de la rama `13.x` y comprobados con `grep` sobre `app/`, `bootstrap/`, `config/`, `routes/` y `tests/`.

| Cambio (impacto según la guía) | ¿Afecta a Kudos? | Evidencia | Qué hacer |
|---|---|---|---|
| Dependencias: `framework ^13`, `tinker ^3`, `phpunit ^12` (alto) | Sí | §2.1 | Cambiarlas en `composer.json` |
| CSRF: `VerifyCsrfToken`/`ValidateCsrfToken` pasan a `PreventRequestForgery`, que además valida el origen con `Sec-Fetch-Site` (alto) | Hoy no: la API no usa sesión ni CSRF. Solo hay una referencia al alias antiguo | `config/sanctum.php:4` y `:84` (`ValidateCsrfToken`, que sigue como alias obsoleto) | Cambiar la referencia a `PreventRequestForgery`. Importa si se adopta la cookie (§3.3) |
| `serializable_classes` en `config/cache.php` (medio) | No: si la clave no existe, Laravel 13 no restringe nada (`CacheManager` de la rama `13.x` usa `?? null`) | Lo que guarda Kudos en la caché son *arrays*, cadenas y números: `CatalogSearch.php:36`, `SoftFail.php:62`, `AbstractTmdbProvider.php:300`, `SitemapService.php:39`, `SimilarItemsService.php:90`, `HomeFeedService.php:86`, `ItemStatsService.php:97`, `NextCategoryItemService.php:60`, `IgdbClient.php:91` (el token, una cadena) y `NotifyWishlistReleasesCommand.php:55` (archivos de `app/`) | Añadir `'serializable_classes' => false` como endurecimiento (protege si se filtra `APP_KEY`). Antes, repasar que siga sin cachearse ningún objeto |
| Prefijos de caché y Redis, y nombre de la cookie de sesión (bajo) | No | `config/cache.php:115`, `config/database.php:110` y `config/session.php:130-133` ya definen los valores con guiones de Laravel 13 | Nada |
| `serialization` de la sesión en `json` (bajo) | Hoy no: la API no abre sesiones | — | Si se adopta la cookie, empezar con `json` (no hay sesiones que conservar) |
| Asunto por defecto del correo de restablecimiento (muy bajo) | No | `app/Notifications/Auth/QueuedResetPassword.php:26` fija su propio asunto | Nada |
| Ámbitos globales quitados dentro de un `where` anidado (bajo) | No | `withTrashed()` solo aparece en cierres de carga ansiosa (`app/Http/Controllers/User/ProfileController.php:57-69`, `app/Http/Controllers/Lists/OwnListController.php:152`) y al empezar una consulta (`app/Console/Commands/Catalog/PurgeStaleCommand.php:30`), nunca dentro de `where(fn …)` | Nada |
| *Polyfill* de PHP 8.5 (`array_first`, `array_last`) (bajo) | No | Con PHP 8.5 el *polyfill* no define nada, y Kudos no tiene *helpers* globales con esos nombres | Nada |
| `Str` *factories*, `JobAttempted`, `QueueBusy`, `Container::call`, `extend` de los *managers*, rutas con dominio, `Js::from`, vistas de paginación, `upsert`/`DELETE` en MySQL | No | Sin usos en el código; no hay `resources/`; la base de datos es PostgreSQL | Nada |
| Métodos nuevos en contratos (`Store`/`Repository::touch`, `Dispatcher::dispatchAfterResponse`, `ResponseFactory::eventStream`, `MustVerifyEmail::markEmailAsUnverified`, tamaños del contrato `Queue`), firma de `Response::throw`/`throwIf`, arranque anidado de modelos, tablas de pivote polimórficas, relaciones restauradas al deserializar colecciones, notificaciones en cola con modelos ausentes y `withScheduling` (muy bajo o bajo) | No | No hay implementaciones propias de esos contratos ni respuestas HTTP propias; `User` implementa `MustVerifyEmail` con el *trait* del framework (`Illuminate\Foundation\Auth\User`); los `booted()` de `app/Models/Item.php:78` y `app/Models/UserList.php:60` solo registran eventos; no hay `MorphPivot` ni `->using()`; ningún *job* ni notificación recibe colecciones de modelos ni usa `DeleteWhenMissingModels`; la programación está en `routes/console.php`, no en `withScheduling()` | Nada |
| Guzzle 8 (no está en la guía: llega como dependencia si no se fija la 7) | Posible, en los tests | Única referencia directa: `tests/Unit/Catalog/Clients/RetryPolicyTest.php:6` (`GuzzleHttp\Psr7\Response`); los clientes del catálogo usan la fachada `Http` | Fijar Guzzle 7 en la misma issue o comprobar que la suite pasa con la 8 |
| PHPUnit 12 (no está en la guía de Laravel) | Probablemente no | Los tests no usan metadatos en comentarios (`@test`, `@dataProvider`): son métodos `test_*` | La suite lo confirmará; no se han revisado el resto de cambios de PHPUnit 12 |

### 2.3 Ruta recomendada

1. **Una issue para Laravel 13** (M): `laravel/framework ^13.0`, `laravel/tinker ^3.0` y `phpunit/phpunit ^12.0`, con Guzzle fijado en `^7.8.2` para no mezclar dos mayores. También la referencia de `config/sanctum.php`, `serializable_classes` y, de paso, Sanctum 4.5 (menor). No hay migraciones. Verificación: la suite completa, `pint --test` y una importación real del catálogo en local, que los tests (con `Http::fake`) no ejercen sobre el transporte de Guzzle.
2. **Despliegue normal:** imagen nueva y sin cambios en `.env`. Reversible volviendo a la imagen anterior.
3. **Después, por separado:** Guzzle 8, PHPUnit 13, spatie/laravel-permission 8 e intervention/image 4. Sus cambios incompatibles no se han revisado en esta auditoría.

Conviene hacerlo antes de cambiar la autenticación (§3.3), para escribir ya contra `PreventRequestForgery`.

## 3. Autenticación

### 3.1 Estado actual

Lo describe la [ADR 0006](../adr/0006-tokens-sanctum.md). Detalles del código:

- El login crea un token por sesión (`app/Http/Controllers/Auth/AuthenticatedSessionController.php:54`). La SPA lo guarda en `localStorage` con Zustand `persist` (`Frontend/src/store/useSessionStore.js:4` y `:21`) y lo envía en cada petición como `Authorization: Bearer` (`Frontend/src/core/axiosClient.js:26`).
- La caducidad es **absoluta**: `config/sanctum.php:53` fija 24 h y Sanctum compara con `created_at` (`vendor/laravel/sanctum/src/Guard.php:128`). Un usuario activo también tiene que volver a iniciar sesión cada 24 h.
- Cada petición autenticada hace un `UPDATE` de `last_used_at` (`vendor/laravel/sanctum/src/Guard.php:56-58`); Sanctum lo hace porque `config('sanctum.last_used_at', true)` vale `true` por defecto (`vendor/laravel/sanctum/src/SanctumServiceProvider.php:112`). Kudos no lee esa columna en ningún sitio.
- `POST /logout` borra el token actual y `POST /logout-all` ("cerrar sesión en todos los dispositivos", `routes/auth.php:42-43`) borra todos los del usuario (`app/Http/Controllers/Auth/AuthenticatedSessionController.php:77-82`).
- Las sesiones abiertas que ve el administrador son los tokens del usuario (`app/Http/Resources/Admin/AdminUserDetailResource.php:43`). "Cerrar todas" borra los tokens (`app/Http/Controllers/Admin/AdminUserController.php:84-85`), igual que el baneo (`app/Actions/BanUserAction.php:33`), el restablecimiento de la contraseña (`app/Http/Controllers/Auth/NewPasswordController.php:41`) y el borrado de la cuenta (`app/Actions/DeleteAccountAction.php:49`).
- CORS no admite credenciales (`config/cors.php:20`) y la API no usa sesiones: `bootstrap/app.php:28-43` no activa `statefulApi()`.

### 3.2 Hallazgos

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| A1 | `Frontend/src/store/useSessionStore.js:21`, `config/sanctum.php:53` | Token *bearer* en `localStorage`, con caducidad absoluta de 24 h | Autenticación SPA de Sanctum con cookie `httpOnly` y "recordarme" (§3.3) | Seguridad (un XSS puede leer el token y usarlo desde fuera mientras no caduque) y experiencia (nuevo login cada día) | L |
| A2 | `routes/auth.php:18-20` | `/login` no lleva el limitador `auth` (6 por minuto e IP, `app/Providers/AppServiceProvider.php:114-116`), que sí llevan `/register` y `/forgot-password`. `LoginRequest` limita por **correo + IP** (`app/Http/Requests/Auth/LoginRequest.php:74-77`) | Añadir también `throttle:auth` | Seguridad: desde una IP se pueden probar contraseñas contra muchos correos distintos sin que salte el límite | S |
| A3 | `routes/auth.php:26-28` | `/reset-password` sin limitador | `throttle:auth` | Seguridad baja: el token tiene 64 caracteres aleatorios; es sobre todo por coherencia y para evitar abusos | S |
| A4 | `config/sanctum.php` (no define `last_used_at`) | Un `UPDATE` en `personal_access_tokens` por cada petición autenticada | `'last_used_at' => false` | Rendimiento: una escritura menos por petición, incluidos los GET. Desaparece por sí solo si se adopta A1 | S |
| A5 | `app/Http/Requests/Auth/LoginRequest.php:42` y `app/Http/Controllers/Auth/AuthenticatedSessionController.php:39` y `:53` | El usuario se lee tres veces en cada login (búsqueda, nueva búsqueda y `refresh()`) | Que `authenticate()` devuelva el usuario | Mantenimiento; rendimiento menor | S |
| A6 | `app/Actions/DeleteAccountAction.php:50` | Borra filas de la tabla `sessions`, pero la API no crea sesiones y en producción `SESSION_DRIVER=redis` (`.env.production.example:40`) | Mantenerlo solo si A1 usa el *driver* `database`; si no, quitarlo | Mantenimiento (hoy no hace nada) | S |

### 3.3 Evaluación: autenticación SPA de Sanctum con cookie

**Por qué es viable.** El *site* es el esquema más el dominio registrable, y `kudos.dcerdan.es` y `api.kudos.dcerdan.es` comparten `dcerdan.es`. Las peticiones del frontend a la API son entre orígenes distintos pero del mismo *site*: el navegador envía una cookie `SameSite=Lax` en `fetch`/XHR con credenciales, así que no hace falta `SameSite=None` ni depende de la política de cookies de terceros. Sanctum ya fuerza `http_only` y `same_site=lax` en las peticiones del frontend (`vendor/laravel/sanctum/src/Http/Middleware/EnsureFrontendRequestsAreStateful.php:38-39`). La ruta `GET /sanctum/csrf-cookie` ya está registrada y `config/cors.php:4` ya la incluye.

**Qué hay que configurar** (variables nuevas o cambiadas, según R9):

| Pieza | Valor en producción | Notas |
|---|---|---|
| `SESSION_DOMAIN` | `.kudos.dcerdan.es` | Para que el frontend lea la cookie `XSRF-TOKEN`. No usar `.dcerdan.es`: se compartiría con cualquier otra web bajo ese dominio. Hoy vale `null` (`.env.production.example:44`) |
| `SANCTUM_STATEFUL_DOMAINS` | `kudos.dcerdan.es` | El valor por defecto (`config/sanctum.php:21-26`) ya añade el *host* de `FRONTEND_URL`, pero sin puerto: en local (`localhost:5174`, o la IP de la red con puerto) no coincide y hay que definirla. Sanctum lo decide con `Referer` u `Origin` (`EnsureFrontendRequestsAreStateful.php`, `fromFrontend()`) |
| `SESSION_SECURE_COOKIE` | `true` | `TrustProxies` ya acepta el *proxy* (`bootstrap/app.php:34`) |
| `SESSION_DRIVER` | `database` (hoy `redis`) | Para poder listar y cerrar las sesiones de un usuario por `user_id`: la tabla `sessions` ya existe con índice en `user_id`. Con Redis no se pueden buscar por usuario |
| `SESSION_LIFETIME` y "recordarme" | Decisión del humano | La sesión caduca por inactividad (`config/session.php:35`, hoy 120 min). Para durar más de 24 h, lo estándar es "recordarme" (`Auth::attempt($credenciales, true)`): una cookie de larga duración que por defecto dura 400 días (`vendor/laravel/framework/src/Illuminate/Auth/SessionGuard.php:62`, 576000 min) y se acorta con `auth.guards.web.remember` (`vendor/laravel/framework/src/Illuminate/Auth/AuthManager.php:142-143`) |
| CORS | `supports_credentials => true` | `allowed_origins` ya es una lista exacta (`config/cors.php:9`), que es lo que exige el modo con credenciales |
| CSRF | El *token* de la cookie `XSRF-TOKEN` en la cabecera `X-XSRF-TOKEN` | axios 1.x solo envía esa cabecera entre orígenes distintos con `withXSRFToken: true`, además de `withCredentials: true`. En Laravel 13, `PreventRequestForgery` acepta sin *token* las peticiones `Sec-Fetch-Site: same-origin`; las `same-site` solo si se llama a `allowSameSite()` (`PreventRequestForgery.php:139-151` de la rama `13.x`). **No conviene activarlo**: daría por buenas las peticiones de cualquier subdominio de `dcerdan.es`. Mejor mantener el *token* |
| Sanctum | `guard => ['web']` (ya está, `config/sanctum.php:40`) y `$middleware->statefulApi()` en `bootstrap/app.php` | — |

**Qué cambia en el código.**
- Backend: el login pasa a `Auth::guard('web')->attempt()` con `session()->regenerate()`, y el *logout* a `logout()` con `invalidate()` y `regenerateToken()`. Para cerrar todas las sesiones de un usuario (`POST /logout-all`, las sesiones del administrador, el baneo, el restablecimiento y el borrado de la cuenta) hay que borrar sus filas de `sessions` **y** rotar su `remember_token`, o la cookie de "recordarme" volvería a abrir sesión y "cerrar sesión en todos los dispositivos" no tendría efecto. Para `/logout-all` también vale `Auth::logoutOtherDevices($password)` (`vendor/laravel/framework/src/Illuminate/Auth/SessionGuard.php:758`), que pide la contraseña y necesita el *middleware* `AuthenticateSession` (ya configurado en `config/sanctum.php:82`); mantiene la sesión actual, así que habría que cerrarla aparte. El recuento del administrador pasa a contar filas de `sessions`. Los 71 archivos de test que usan `actingAs` no cambian; los 6 que envían el token a mano, sí. `sanctum:prune-expired` (`routes/console.php:93`) deja de hacer falta cuando ya no quedan tokens.
- Frontend: `withCredentials` y `withXSRFToken` en `core/axiosClient.js`, un `GET /sanctum/csrf-cookie` antes del login, y la sesión guardada solo como "hay usuario" (sin token) en `useSessionStore.js`. El 401 sigue significando "sesión caducada".
- Documentación: una ADR 0007 que sustituya a la 0006, y `docs/infra/produccion.md` §3 con las variables.

**Trampa del despliegue.** En cuanto `statefulApi()` está activo, toda petición cuyo `Referer`/`Origin` esté en los dominios *stateful* pasa por la sesión y el CSRF, **aunque lleve un *bearer***: el *pipeline* se decide solo con `fromFrontend()` (`EnsureFrontendRequestsAreStateful.php:24` y `:54`). Un frontend antiguo que siga enviando el token recibiría un 419 en cada POST. Al revés también falla: una petición entre orígenes con `withCredentials` necesita `Access-Control-Allow-Credentials: true` en la respuesta y en el *preflight*, y hoy la API responde sin él (`config/cors.php:20`), así que el navegador bloquearía todas las peticiones. Orden propuesto:
1. API: `supports_credentials => true`, `SESSION_DOMAIN` y el resto de variables de sesión, **sin** `statefulApi()`. Con el *bearer* no cambia nada.
2. Frontend: `withCredentials`, `withXSRFToken` y la llamada a `/sanctum/csrf-cookie`, sin dejar de enviar el *bearer*. Con la API todavía sin estado, solo añade una petición.
3. API: `statefulApi()` y el login con sesión. Durante 24 h siguen valiendo los tokens antiguos para quien no recargue la página.
4. Frontend: deja de guardar y enviar el token. Después, la API deja de emitirlos.

Quien ya tenga sesión con token no habrá pedido `/sanctum/csrf-cookie`: si su primera petición después del paso 3 es un POST, recibe un 419. Por eso la SPA debe pedir la cookie al arrancar (y tras un 419, antes de reintentar), no solo antes del login.

**Alternativas descartadas.**
- *Mantener el* bearer *con tokens más largos o renovables* (Sanctum admite `expires_at` por token): resuelve la duración, pero no el riesgo de XSS, y obliga a escribir la rotación.
- *Token en una cookie `httpOnly` leída por un* middleware *propio*: no es un patrón de Sanctum y necesita CSRF igualmente.
- *Un* proxy *en Vercel* (*backend-for-frontend*): mismo *site* sin cambiar la API, pero añade una capa y latencia, y `Frontend/api/` solo tiene hoy la función de metadatos.

**Recomendación.** Adoptar la cookie, después de Laravel 13. La duración de la sesión y de "recordarme" es una decisión de producto (guía §6): proponer 30 días de "recordarme" con renovación por uso, a confirmar por el humano. Las *previews* de Vercel (`*.vercel.app`) no son del mismo *site*, pero no hay pérdida: hoy tampoco pueden llamar a la API de producción, porque CORS solo admite `FRONTEND_URL` (`https://kudos.dcerdan.es` en `.env.production.example:38`).

## 4. Patrones heredados

Cada hallazgo indica dónde está (en las tablas, ruta relativa a `Backend/app/`; en el texto, a `Backend/`), el patrón actual, el recomendado, el impacto y el esfuerzo.

### 4.1 Validación fuera de los Form Requests

`grep` de `->validate(`, `Validator::make` y `$this->validate(` en `app/` y `routes/`: solo dos casos, los dos heredados de Breeze.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| V1 | `Http/Controllers/Auth/PasswordResetLinkController.php:23-25` | `$request->validate()` en el controlador | `ForgotPasswordRequest` con mensajes en español, como `LoginRequest` y `RegisterRequest` | Coherencia; mensajes de validación | S |
| V2 | `Http/Controllers/Auth/NewPasswordController.php:27-31` | Igual, con `Rules\Password::defaults()` | `ResetPasswordRequest` | Igual | Incluido en V1 |

### 4.2 `env()` fuera de `config/`

Ninguno. La única aparición fuera de `config/` es un comentario de `tests/Unit/Catalog/CatalogConfigTest.php:24`.

### 4.3 *Services* y *Actions*

Las 20 *Actions* son casos de uso de escritura y los 14 *Services* de la raíz (más `Media/`), lógica reutilizable o de lectura. Las escrituras que se quedan en los controladores son de una sola sentencia (por ejemplo `app/Http/Controllers/Category/CategoryController.php:47` o `app/Http/Controllers/Item/ItemController.php:61`), lo que la convención admite. Dos casos fuera de la regla:

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| S1 | `Http/Controllers/Auth/RegisteredUserController.php:25-54` | Transacción de cinco pasos (usuario, rol, asignación del rol, perfil y verificación) en el controlador, leyendo `$request->name` con propiedades mágicas (`:28-30`). Responde con un *array* en línea (`:61-65`) en lugar de un Resource | `RegisterUserAction` que reciba `$request->validated()`; la respuesta, con un Resource (sin cambiar los campos, R7) | Coherencia con la convención; facilita cambiar el login (§3.3) | S |
| S2 | `Services/KudosService.php:21` | `processDailyLogin()` es una escritura transaccional que solo llama `Http/Controllers/User/DailyRewardController.php` | Se puede dejar: comparte `awardIfFirst` con los otros dos métodos del servicio. Si se toca, `ClaimDailyRewardAction` | Bajo | S (opcional) |

### 4.4 Código muerto

No hay clases sin referencias: todos los comandos están programados en `routes/console.php` o probados. Hay métodos públicos que no llama nadie (ni en `app/` ni en `tests/`):

| # | Dónde | Qué | Recomendado | Esfuerzo |
|---|---|---|---|---|
| M1 | `Models/Category.php:52-55` | Relación `activeItems()` | Borrarla | S |
| M2 | `Services/Media/MediaManager.php:71` | `processCategory()`: las categorías guardan la imagen como URL (`Http/Requests/Category/StoreCategoryRequest.php:35`), no la suben | Borrarlo | Incluido en M1 |
| M3 | `Contracts/Media/MediaStorageInterface.php:20` y `Services/Media/LaravelMediaStorage.php:27` | `storeUploadedFile()`: las subidas pasan por `TemporaryUploadStore` | Quitarlo de la interfaz y de la implementación | Incluido en M1 |
| M4 | `Contracts/Media/ImageProcessorInterface.php:12` y `Services/Media/InterventionImageProcessor.php:80` | `extractMeta()` público (el privado `extractMetaFromInstance` sí se usa) | Quitarlo de la interfaz y de la implementación | Incluido en M1 |

> Nota (2026-12-14): M1-M4 están hechos. M1-M3 se borraron en #222 (PR #268) y M4 (`extractMeta()` y su test) en #271. La tabla se conserva como estaba al hacer la auditoría.

Más A6 (§3.2), que hoy no hace nada.

### 4.5 Consultas sin índice evidente

Índices leídos de `pg_indexes` en `testing`. PostgreSQL no indexa las claves foráneas por sí solo. Tamaño esperado del catálogo: unos 26.000 ítems a largo plazo ([pipeline-catalogo.md](../integraciones/pipeline-catalogo.md)).

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| I1 | `items.creator_id`, `kudos_transactions.user_id`, `list_items.item_id` | Claves foráneas sin índice que empiece por ellas. Se consultan en el filtro por creador del administrador (`Models/Item.php:168`), en la exportación de la cuenta (`Http/Controllers/User/ProfileController.php:71`) y en los `ON DELETE` (`SET NULL` en `items`, `CASCADE` en los otros dos) al borrar un usuario o un ítem | Un índice en cada una, en una migración nueva (R5) | Rendimiento: hoy cada borrado recorre la tabla entera | S |
| I2 | `lists.cover_item_id`, `proposals.reviewed_by`, `item_comments.hidden_by`, `reports.resolved_by` | Claves foráneas sin índice, solo usadas en el `ON DELETE SET NULL` | Nada por ahora: tablas pequeñas y borrados raros | Bajo | — |
| I3 | `Services/NextCategoryItemService.php:156`, `Services/OnboardingItemsService.php:51`, `Services/SimilarItemsService.php:172`, `Services/HomeFeedService.php:155` | Ordenan por `popularity` después de filtrar por `category_id` y `status`. Los índices compuestos de `items` cubren `bayes_score`, `quality_score` y `released_at`, pero no `popularity` | Medir con `EXPLAIN ANALYZE` sobre un volumen realista (semilla grande, nunca contra producción) y, si se ordena en memoria, añadir `(category_id, status, popularity)` | Rendimiento: la portada y los similares se cachean, pero `OnboardingItemsService` no | S |
| I4 | `Models/Item.php:151-152` | Los órdenes `recent` (`created_at`) y `name` del listado público, sin índice compuesto | Medirlo junto a I3 | Bajo | Incluido en I3 |

### 4.6 Estilo anterior a Laravel 11-12 (sin issue)

Funciona y no merece una issue propia; conviene adoptarlo al tocar cada archivo, sin refactorizar en masa (R6):
- 11 modelos usan la propiedad `$casts` y solo `app/Models/User.php` el método `casts()`.
- 20 ámbitos locales con el prefijo `scopeX`; Laravel 12 ya trae el atributo `#[Scope]` (`vendor/laravel/framework/src/Illuminate/Database/Eloquent/Attributes/Scope.php`).
- Inyección sin promoción de propiedades en `app/Http/Controllers/User/DailyRewardController.php:17-19`.
- `app/Catalog/Providers/WikidataPlaceProvider.php` tiene 865 líneas y 29 métodos: consultas SPARQL, clasificación y proyección en una sola clase. Dividirla solo cuando haya que cambiarla.

## 5. Documentación de la API

| | phpDocumentor (hoy) | OpenAPI generado con Scramble |
|---|---|---|
| Qué documenta | Las clases PHP de `app/`, `routes/` y `database/` (`.github/workflows/docs.yml:22-33`): una referencia del código, no de la API HTTP | Las 88 rutas de `/api` con sus parámetros, los cuerpos (a partir de las reglas de los Form Requests) y las respuestas (a partir de los Resources), en OpenAPI 3.1 |
| Dónde se publica | GitHub Pages en cada *push* a `main` | Una página en `/docs/api` (según su documentación, solo en `local` por defecto) y un JSON exportable en el CI para publicarlo en Pages |
| Fuente de la verdad del contrato | `Backend/docs/api-contract.md`, escrito a mano (271 líneas) | El propio código; `api-contract.md` se quedaría con las convenciones (sobre, errores, R7) |
| Dependencia | Imagen Docker `phpdoc/phpdoc:3`, solo en el CI | `dedoc/scramble` 0.13.55, licencia MIT, gratuita (la edición Pro es de pago y no hace falta), con `illuminate/contracts` `^10.0\|^11.0\|^12.0\|^13.0` (`composer show -a`). Versión 0.x: fijarla exacta |
| Uso real | Para el contrato, `docs/README.md` remite a `api-contract.md`, no a esta web | El frontend y las revisiones podrían comprobar un campo sin leer el controlador |

**Riesgos de Scramble en Kudos.** Los controladores responden con los *helpers* de `app/Http/Controllers/Controller.php` (`respondError` `:28`, `respondData` `:52`, `respondMutation` `:72` y `respondList` `:96`, en unas 100 llamadas), que envuelven los Resources en `{data, meta, message}`. Hay que comprobar si Scramble infiere el tipo a través de esos métodos; si no, habría que documentarlos con anotaciones o una extensión. Lo mismo para el formato de error `{"error": {"code", "message", "details"}}` de `bootstrap/app.php` (por ejemplo, la validación en `:82-95`), que no es el de Laravel por defecto.

**Recomendación.** Una prueba de concepto (M): instalar Scramble con versión fija, ver qué infiere de cinco rutas representativas (una lista paginada, una ficha, una mutación, un 422 y un 401) y, si el resultado es fiable, sustituir el *job* de phpDocumentor por la exportación del JSON en el CI. Si no lo es, retirar igualmente phpDocumentor, que no aporta a la API, y dejar `api-contract.md` como única referencia.

**Resultado (#244).** Scramble sigue los `respond*` hasta el sobre `{data, meta, links, message}` y los Resources, pero por sí solo documentaba como obligatorias las claves que solo se añaden a veces, publicaba `meta` como un `string` cuando la llamada no la pasa (63 de 89 respuestas), no entendía un estado condicional (`status: $wasExisting ? 200 : 201`) y daba los errores con el formato de Laravel. Dos extensiones en `Backend/app/OpenApi/` lo corrigen, y el *job* de phpDocumentor se ha sustituido por la exportación de la especificación. Quedan 16 avisos `JR001` (Resources sin `@mixin` del modelo, con algunos campos tipados como `string`).

## 6. Lo que ya está bien

- Errores con un formato único (`bootstrap/app.php`) y respuestas con Resources; validación en Form Requests salvo los dos casos de V1.
- `env()` solo dentro de `config/`; parámetros ajustables en `config/*.php`.
- Revocación completa de sesiones al banear, restablecer la contraseña o borrar la cuenta; tokens caducados purgados cada día; limitadores en el registro y la recuperación (por IP) y en la búsqueda y la importación del catálogo (por usuario).
- `Model::preventLazyLoading()` fuera de producción (`app/Providers/AppServiceProvider.php:59`).
- Las dependencias de terceros (Sanctum, spatie/laravel-permission, Pail, Sail) ya admiten Laravel 13, y la configuración ya sigue los valores por defecto de Laravel 13 para los prefijos.
- Índices parciales donde la regla de negocio lo pide (una reseña por usuario e ítem, una denuncia pendiente por usuario y contenido) e idempotencia de los kudos con `action_key` único.

## 7. Issues propuestas para la etapa 2

Ordenadas por prioridad: primero lo que tiene fecha límite y lo que desbloquea a las demás.

| Prioridad | Issue propuesta | Hallazgos | Esfuerzo | Depende de |
|---|---|---|---|---|
| 1 | **Backend: Laravel 13.** `framework ^13`, `tinker ^3`, `phpunit ^12`, Guzzle fijado en 7, `PreventRequestForgery` en `config/sanctum.php`, `serializable_classes => false` y Sanctum 4.5. Antes del 24 de febrero de 2027 | §2 | M | — |
| 2 | **Backend: endurecer el login.** `throttle:auth` en `/login` y `/reset-password`, `last_used_at` desactivado, un solo acceso al usuario en el login y Form Requests para la recuperación de la contraseña | A2-A5, V1-V2 | S | — |
| 3 | **Decisión: autenticación con cookie y duración de la sesión.** El humano decide si se adopta y la duración de "recordarme"; se escribe la ADR 0007, que sustituye a la 0006 | A1, §3.3 | S | — |
| 4 | **Backend y frontend: autenticación SPA de Sanctum con cookie `httpOnly`.** Variables de sesión, CORS con credenciales, CSRF, sesiones en `database`, revocación con `remember_token` (incluido `/logout-all`) y despliegue en cuatro pasos alternando la API y el frontend | A1, A6, §3.3 | L | 1, 3 y 5 |
| 5 | **Backend: registro en una Action y limpieza de código muerto.** `RegisterUserAction`, Resource en la respuesta y borrado de M1-M4 | S1, M1-M4 | S | — |
| 6 | **Backend: índices de claves foráneas y del orden por popularidad.** Migración con I1 y, tras medir, I3-I4 | I1, I3, I4 | S | — |
| 7 | **Backend: documentación OpenAPI con Scramble.** Prueba de concepto y, si sirve, sustituir phpDocumentor en el CI. Hecha: sustituido (§5) | §5 | M | 1 |
| 8 | **Backend: evaluar las siguientes mayores.** Guzzle 8, PHPUnit 13, spatie/laravel-permission 8 e intervention/image 4 | §2.3 | S (evaluación) | 1 |

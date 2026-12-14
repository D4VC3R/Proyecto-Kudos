# ADR 0007: Autenticación SPA de Sanctum con cookie de sesión

**Estado:** aceptada; sustituye a la [0006](0006-tokens-sanctum.md). Se despliega en cuatro pasos y, hasta terminar el cuarto, el *bearer* sigue funcionando. En el código están los pasos 1 a 3.

## Contexto

Con la [ADR 0006](0006-tokens-sanctum.md), la SPA guarda un token de Sanctum en `localStorage` y lo envía como `Authorization: Bearer`. Eso tiene dos problemas ([auditoría del backend](../auditorias/backend.md) §3):
- cualquier script de la página puede leer el token: un XSS lo robaría y podría usarlo desde fuera mientras no caduque;
- la caducidad es absoluta (24 h): un usuario activo tiene que volver a iniciar sesión cada día.

El frontend (`kudos.dcerdan.es`) y la API (`api.kudos.dcerdan.es`) son orígenes distintos pero del mismo *site* (`dcerdan.es`): el navegador envía una cookie `SameSite=Lax` en las peticiones con credenciales entre ellos, sin depender de la política de cookies de terceros.

## Decisión

La SPA se autentica con la **sesión de Sanctum** en una cookie `httpOnly`, protegida contra CSRF con la cookie `XSRF-TOKEN` y la cabecera `X-XSRF-TOKEN`:
- CORS admite credenciales (`supports_credentials`) solo para la lista exacta de `FRONTEND_URL`;
- la sesión vive en la tabla `sessions` (`SESSION_DRIVER=database`), para poder listar y cerrar las de un usuario;
- la cookie se emite para `.kudos.dcerdan.es` (`SESSION_DOMAIN`), solo por HTTPS (`SESSION_SECURE_COOKIE`), y Sanctum trata como *stateful* las peticiones de `kudos.dcerdan.es` (`SANCTUM_STATEFUL_DOMAINS`). Las variables están en [infra/produccion.md](../infra/produccion.md) §3;
- no se usa `allowSameSite()` de `PreventRequestForgery`: daría por buenas las peticiones de cualquier subdominio de `dcerdan.es`;
- la sesión caduca tras `SESSION_LIFETIME` minutos sin actividad (120). Con "Recordarme" (`remember: true` en `POST /login`), una cookie `httpOnly` (`remember_web_…`) vuelve a abrir la sesión durante **30 días** desde el login (`auth.guards.web.remember`); no se renueva con el uso.

### Despliegue en cuatro pasos

Hacerlo de una vez rompe todas las peticiones: con `statefulApi()` activo, una petición del frontend pasa por la sesión y el CSRF **aunque lleve el *bearer*** (un frontend antiguo recibiría un 419 en cada POST); y un frontend con `withCredentials` contra una API sin `Access-Control-Allow-Credentials` ve todas sus peticiones bloqueadas por el navegador. Por eso se alternan la API y el frontend, y cada paso funciona con el anterior:

1. **API:** CORS con credenciales y las variables de sesión, **sin** `statefulApi()`. Con el *bearer* no cambia nada.
2. **Frontend:** `withCredentials`, `withXSRFToken` y `GET /sanctum/csrf-cookie` al arrancar, antes del login y tras un 419 (antes de reintentar), sin dejar de enviar el *bearer*. Con la API sin estado, solo añade una petición.
3. **API:** `statefulApi()` y el login con sesión (`Auth::guard('web')->attempt()`, `session()->regenerate()`; el *logout* con `invalidate()` y `regenerateToken()`). Cerrar todas las sesiones de un usuario (`/logout-all`, el administrador, el baneo, el restablecimiento de la contraseña y el borrado de la cuenta) borra sus filas de `sessions` y rota su `remember_token`. Los tokens ya emitidos siguen valiendo hasta que caducan (24 h).
4. **Frontend:** deja de guardar y enviar el token. Después, la API deja de emitirlos y sobra `sanctum:prune-expired`.

**Cómo quedó el paso 3:**
- El login comprueba la suspensión antes de abrir la sesión (`attemptWhen`): a una cuenta suspendida no se le abre ni se le pone la cookie de "Recordarme". Una petición que no viene del frontend no tiene sesión y solo recibe el token.
- `POST /logout` cierra solo el dispositivo actual (`logoutCurrentDevice()`, que no rota `remember_token`: el "Recordarme" de los otros dispositivos sigue valiendo) y revoca el token que llegue, aunque Sanctum haya autenticado con la cookie.
- Cerrar todas las sesiones es `User::revokeAllSessions()`; `/logout-all` y el borrado de la cuenta cierran además la sesión de la propia petición, para que el navegador se quede sin sus cookies. `meta.revoked_tokens` de `POST /admin/users/{user}/sessions/revoke` cuenta las filas de `sessions` borradas: el nombre se mantiene por el contrato.
- `sessions_count` del detalle de usuario del panel cuenta las filas de `sessions` con actividad dentro de `SESSION_LIFETIME`.
- Los E2E usan la sesión con cookie: `SESSION_DRIVER=database` y la SPA como dominio *stateful* ([frontend/e2e.md](../frontend/e2e.md) §4).

## Consecuencias

- Ningún script de la página puede leer la credencial. Un XSS todavía puede hacer peticiones desde la propia página mientras esté abierta, pero no llevarse la sesión.
- La sesión caduca por inactividad y no cada 24 h; con "Recordarme", el usuario no vuelve a iniciar sesión en 30 días.
- Las peticiones que escriben necesitan el *token* CSRF: la SPA pide `/sanctum/csrf-cookie` y axios lo envía en `X-XSRF-TOKEN`.
- El panel de administración cuenta las sesiones abiertas con las filas de `sessions` en lugar de los tokens.
- Las *previews* de Vercel (`*.vercel.app`) no son del mismo *site*, pero tampoco pueden llamar hoy a la API de producción, porque CORS solo admite `FRONTEND_URL`.
- Mientras dure la transición conviven los dos mecanismos: el login abre la sesión y además emite el token de la [0006](0006-tokens-sanctum.md), y cerrar sesiones revoca los dos.

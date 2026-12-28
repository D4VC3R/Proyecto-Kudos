# ADR 0007: Autenticación SPA de Sanctum con cookie de sesión

**Estado:** aceptada; sustituye a la [0006](0006-tokens-sanctum.md).

## Contexto

Con la [ADR 0006](0006-tokens-sanctum.md), la SPA guarda un token de Sanctum en `localStorage` y lo envía como `Authorization: Bearer`. Eso tiene dos problemas:
- cualquier script de la página puede leer el token: un XSS lo robaría y podría usarlo desde fuera mientras no caduque;
- la caducidad es absoluta (24 h): un usuario activo tiene que volver a iniciar sesión cada día.

El frontend (`kudos.dcerdan.es`) y la API (`api.kudos.dcerdan.es`) son orígenes distintos pero del mismo *site* (`dcerdan.es`): el navegador envía una cookie `SameSite=Lax` en las peticiones con credenciales entre ellos, sin depender de la política de cookies de terceros.

## Decisión

La SPA se autentica con la **sesión de Sanctum** en una cookie `httpOnly`, protegida contra CSRF con la cookie `XSRF-TOKEN` y la cabecera `X-XSRF-TOKEN`:
- CORS admite credenciales (`supports_credentials`) solo para la lista exacta de `FRONTEND_URL`;
- la sesión vive en la tabla `sessions` (`SESSION_DRIVER=database`), para poder listar y cerrar las de un usuario;
- la cookie se emite para `.kudos.dcerdan.es` (`SESSION_DOMAIN`), solo por HTTPS (`SESSION_SECURE_COOKIE`), y Sanctum trata como *stateful* las peticiones de `kudos.dcerdan.es` (`SANCTUM_STATEFUL_DOMAINS`). Las variables están en [infra/produccion.md](../infra/produccion.md) §3;
- no se usa `allowSameSite()` de `PreventRequestForgery`: daría por buenas las peticiones de cualquier subdominio de `dcerdan.es`;
- la sesión caduca tras `SESSION_LIFETIME` minutos sin actividad (120). Con "Recordarme" (la casilla del login, que envía `remember: true` en `POST /login`), una cookie `httpOnly` (`remember_web_…`) vuelve a abrir la sesión durante **30 días** desde el login (`auth.guards.web.remember`); no se renueva con el uso;
- la SPA no guarda ninguna credencial: en `localStorage` solo están los datos del usuario, y un 401 significa "sesión caducada".

El cambio se dividió en cuatro pasos, alternando la API y el frontend, para que cada uno funcionara con el anterior.

### Reglas que quedan

- **El registro abre la sesión** de la cuenta nueva, como el login pero siempre sin "Recordarme".
- **Suspensión:** el login la comprueba antes de abrir la sesión (`attemptWhen`), así que a una cuenta suspendida no se le pone ni la cookie de "Recordarme".
- **Una petición que no viene del frontend** comprueba las credenciales, pero no tiene sesión ni recibe nada con lo que autenticarse: el login responde solo con `status` y `user`. El registro crea la cuenta, pero tampoco abre sesión.
- **`POST /logout`** cierra solo el dispositivo actual (`logoutCurrentDevice()`): no rota `remember_token`, y el "Recordarme" de los otros dispositivos sigue valiendo.
- **Cerrar todas las sesiones** es `User::revokeAllSessions()`: borra las filas de `sessions` y rota `remember_token`. `/logout-all` y el borrado de la cuenta cierran además la sesión de la propia petición, para que el navegador se quede sin sus cookies.
- **Las peticiones a medias no reabren una sesión cerrada**, aunque se atiendan después del cierre:
  - `DatabaseSessionHandler` solo guarda una sesión iniciada en una fila que siga siendo de ese usuario. La fila borrada puede haber vuelto a crearse, anónima, con el mismo id.
  - `AuthenticateSession` marca las sesiones que abre la cookie de "Recordarme" y las rechaza si la petición ya no trae esa cookie o si `remember_token` ha cambiado. Por eso esas sesiones se cortan a los 30 días del login, aunque estén en uso.
- **Un 419 se repite una sola vez, a solas:** la SPA espera a sus peticiones a medias, retiene las nuevas, pide otro token y repite la que falló. Con la sesión caducada y "Recordarme", cada lectura abre una sesión nueva y borra la fila de la anterior, que puede ser la del token recién pedido. No cubre las lecturas de otra pestaña: si el segundo intento también falla, llega como error.
- **La web solo da la sesión por cerrada si la API lo confirma** (o si responde 401). Si `POST /logout` falla, el usuario sigue dentro y se le avisa.
- **Panel:** `meta.revoked_tokens` cuenta las filas de `sessions` borradas (el nombre se mantiene por el contrato), y `sessions_count`, las que han tenido actividad dentro de `SESSION_LIFETIME`.
- **`guest` es `RejectIfAuthenticated`:** con una sesión abierta, `POST /login`, `/register` y `/recover` responden 409 `already_authenticated` en lugar del 302 del framework, que la SPA no entiende. La SPA, que solo muestra esos formularios cuando cree que no hay sesión, cierra la que no conocía (`POST /logout`) y repite la petición una vez.
- **La API no acepta tokens Bearer:** una petición que solo trae `Authorization` es anónima. `AppServiceProvider` hace que Sanctum ni lo busque (`getAccessTokenFromRequestUsing`): la tabla `personal_access_tokens` ya no existe. En los tests se entra con `actingAs($user, 'sanctum')`.

## Consecuencias

- Ningún script de la página puede leer la credencial. Un XSS todavía puede hacer peticiones desde la propia página mientras esté abierta, pero no llevarse la sesión.
- La sesión caduca por inactividad y no cada 24 h; con "Recordarme", el usuario no vuelve a iniciar sesión en 30 días.
- Las peticiones que escriben necesitan el *token* CSRF: la SPA pide `/sanctum/csrf-cookie` y axios lo envía en `X-XSRF-TOKEN`.
- El panel de administración cuenta las sesiones abiertas con las filas de `sessions` en lugar de los tokens.
- Las *previews* de Vercel (`*.vercel.app`) no son del mismo *site*, pero tampoco pueden llamar hoy a la API de producción, porque CORS solo admite `FRONTEND_URL`.
- Sin "Recordarme", la sesión caduca a las 2 horas sin actividad.

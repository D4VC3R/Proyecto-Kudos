# ADR 0006: Autenticación con tokens de Sanctum

**Estado:** sustituida por la [0007](0007-cookie-sanctum.md). Desde el paso 4 de su despliegue, el login ya no emite tokens y la SPA no los guarda.

## Contexto

El frontend (Vercel, `kudos.dcerdan.es`) y la API (VPS, `api.kudos.dcerdan.es`) se despliegan por separado. La autenticación por cookies de sesión de Sanctum exige configurar dominios *stateful*, CORS con credenciales y CSRF entre los dos orígenes, y complica los clientes que no son navegador.

## Decisión

La API usa **tokens personales de Sanctum** (`personal_access_tokens`) enviados como `Authorization: Bearer`:
- el login crea un token por sesión (`createToken('auth_token')`) y la SPA lo guarda en `localStorage` (`kudos_session`, Zustand con `persist`);
- los tokens caducan a las 24 h (`sanctum.expiration`) y `sanctum:prune-expired` borra los caducados cada día;
- `POST /logout` revoca el token actual y `POST /logout-all`, todos los del usuario; restablecer la contraseña, banear al usuario o borrar la cuenta también los revocan todos.

## Consecuencias

- La API es *stateless* para el frontend: no hay cookies, CSRF ni CORS con credenciales.
- Un token en `localStorage` es legible por cualquier script de la página: un XSS podría robarlo. Lo acotan la caducidad corta, la revocación y no pintar HTML sin sanear.
- Al caducar el token, la SPA recibe un 401 y el usuario vuelve a iniciar sesión.
- El panel de administración muestra las sesiones abiertas de un usuario contando sus tokens.

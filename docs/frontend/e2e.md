# Frontend: tests E2E (Playwright)

Comprueban de punta a punta, con un navegador de verdad, que los flujos críticos siguen funcionando: la SPA compilada contra la API de Laravel con PostgreSQL. No buscan cubrirlo todo ni comparar capturas.

## 1. Qué cubren

| Archivo | Flujo |
|---|---|
| `Frontend/e2e/auth.spec.js` | Registro por el formulario, inicio de sesión (con el onboarding saltado), cierre de sesión desde el menú de usuario y que la sesión no vuelve al recargar. «Recordarme»: sin marcar no hay cookie `remember_web_…` y `kudos_session` solo guarda `user` y `onboardingPending`; marcado, la cookie es `httpOnly` y dura 30 días. Con una sesión de la API que la SPA ha olvidado (`kudos_session` borrado), el login recibe un 409, cierra esa sesión y entra |
| `Frontend/e2e/csrf.spec.js` | La cookie CSRF de Sanctum ([ADR 0007](../adr/0007-cookie-sanctum.md), paso 2): cada carga de la SPA y el envío del login piden `/sanctum/csrf-cookie`, la SPA puede leer `XSRF-TOKEN`, las lecturas no llevan `X-XSRF-TOKEN` y el *logout* no lleva `Authorization`, sino `X-XSRF-TOKEN` con su valor y las cookies de la API; un 419 simulado (`page.route`) en el login hace pedir otra vez la cookie y repetir el login, que entra, y un segundo 419 seguido llega como error sin otro reintento. La API y la SPA están en `127.0.0.1` con distinto puerto (mismo *site*, como en producción, pero sin subdominios: no prueban `SESSION_DOMAIN`) |
| `Frontend/e2e/account-forms.spec.js` | Formularios de cuenta (login, registro, recuperar y restablecer la contraseña): sus atributos `autocomplete`, `autocorrect` y `enterkeyhint`; con un email mal escrito y Enter, sale el mensaje de Zod (sin la validación nativa) y el foco va al primer campo con error; los campos del login siguen activos con su envío retenido; la región `aria-live` calla los errores del envío, anuncia, con la etiqueta delante, los que cambian al corregir un campo y el 422 de un email ya registrado; el perfil no se guarda con la fecha de nacimiento a medio borrar |
| `Frontend/e2e/vote.spec.js` | Votar «Me encantó» en `/series/vote` y ver «Tu nota: 10» en la ficha del ítem. La ficha todavía no tiene botones de voto: cuando los tenga, el test debe votar desde ella |
| `Frontend/e2e/lists.spec.js` | Crear una lista en «Mis listas», añadirle un ítem desde su ficha con «Añadir a lista» y ver «1 elemento» en la tarjeta de la lista |
| `Frontend/e2e/modal.spec.js` | El `Modal` con el teclado, sobre «Nueva lista» de «Mis listas»: se abre con Enter como diálogo modal (`:modal`) con el título en `h1` y el foco dentro; Tab y Shift+Tab no salen a la página; Escape lo cierra y el foco vuelve a «Nueva lista»; el clic fuera lo cierra; con la creación retenida (`isBusy`), ni tres Escape seguidos ni el clic fuera lo cierran. Con el disparador ya desaparecido (la opción «Reportar» del menú «⋯» de una lista ajena), Escape devuelve el foco a `returnFocusRef`; un segundo reporte de esa lista (409) muestra el error dentro del modal; y un `close` que llega con el diálogo ya reabierto (lo que provoca StrictMode en desarrollo) no lo cierra. La recompensa diaria se da por recogida (`page.route`) para que no se abra encima |
| `Frontend/e2e/dropdowns.spec.js` | Los cuatro desplegables con el teclado: el menú de usuario (Intro enfoca el primero, ↑/↓, Inicio, Fin; Escape cierra y devuelve el foco a la píldora; ↑ abre por el final; Tab cierra; elegir un tema no lo cierra y un clic fuera, sí), el "⋯" de una lista ajena (enfoca «Reportar», Escape y Tab), la campana con una notificación simulada (`page.route`; es un panel sin `role="menu"` que se recorre con Tab, Escape y clic fuera) la campana a 390 px (a 16 px o más de cada borde) y el ☰ a 390 px (a todo el ancho bajo la cabecera, sin `role="menu"`, el Tab entra y, tras el último elemento, sale y lo cierra). Que cada uno es un `:popover-open`, y que el menú de usuario y el ☰ siguen funcionando sin *invoker commands* (con `popovertarget`) y sin popover (borrando `HTMLButtonElement.prototype.command` y `HTMLElement.prototype.popover` antes de cargar) |
| `Frontend/e2e/item-detail.spec.js` | Abrir la ficha desde una tarjeta de «Explorar»: con la API de la ficha retenida, el `h1` ya está (sale del ítem de la tarjeta, con la columna en `aria-busy`), se abre una transición de vista y la página no suma `animate-fade-in`. Con `prefers-reduced-motion`, la tarjeta navega sin transición. Con el ratón posado en la tarjeta, la ficha se pide antes del clic y se abre completa, sin esqueleto ni segunda petición. En un móvil (412 px, táctil), arrastrar la página con el dedo desde la tarjeta (`Input.dispatchTouchEvent` del protocolo de DevTools) no la precarga, y tocarla la abre |
| `Frontend/e2e/reduced-motion.spec.js` | El movimiento reducido por componente, con `prefers-reduced-motion` en `reduce` y en `no-preference`: la cascada de las tarjetas de «Explorar» solo se anima sin `reduce`; el paso «¿Lo conoces?» de la pantalla de votar sube sin `reduce` y se funde con él; el botón «Volver arriba» oculto solo encoge sin `reduce` y se funde en los dos; un `animate-spin` gira en 1 s o en 6 s; tras votar, la barra y el icono del toast solo se animan con `transform` sin `reduce`; el `Modal` solo se desplaza sin `reduce`, se funde en los dos y se abre y se cierra con Escape |
| `Frontend/e2e/color-scheme.spec.js` | La meta `color-scheme` con el sistema en oscuro: sin el JavaScript de la aplicación (sus *assets* cortados), el script en línea de `index.html` la deja en `dark` con el modo del sistema y en `light` con el claro guardado, y pone o no la clase `dark`; con la aplicación cargada, el interruptor de la cabecera la cambia y coincide con el `color-scheme` calculado de `<html>` |
| `Frontend/e2e/item-grid.spec.js` | La vuelta a «Explorar» desde una ficha con una ventana de móvil (412 px): con tres páginas de 20 tarjetas simuladas (`page.route`, copias del ítem de los E2E con títulos de una y de dos líneas), bajar con la rueda hasta la tarjeta 41, abrirla y volver atrás la deja a la vista y en la misma posición (±2 px). Protege contra reservas de alto que no coinciden con las tarjetas, como `content-visibility` con `contain-intrinsic-size`, que se acumulan fila a fila |
| `Frontend/e2e/navigation.spec.js` | Scroll y foco al cambiar de página, con una ventana de 480 px de alto: desde el pie a «Privacidad», la página nueva empieza arriba con el foco en `main` y el Tab sigue desde ella; atrás y adelante recuperan la posición de cada entrada. Después, «Saltar al contenido» deja `main` bajo la cabecera (el ancla no recupera la posición de la portada). Desde una tarjeta de «Explorar», la ficha se abre arriba con la transición del póster (que empieza: `ready` se resuelve) y atrás vuelve a la posición del clic. Desde esa ficha, una tarjeta de Similares (simulados con `page.route`) abre la siguiente también con la transición, sin dos `poster`. Las pestañas del perfil cambian la URL con las flechas sin mover el scroll ni el foco. Atrás con «Nueva lista» abierto, o con el modal global «Añadir a una lista», cierra el modal y deja el foco en `main`; adelante no lo reabre |

## 2. Cómo se ejecutan en local

En el host no hay Node: todo va en Docker. Desde `Frontend/`:

```bash
docker compose -f compose.e2e.yml run --rm playwright
docker compose -f compose.e2e.yml down
```

La primera orden levanta la base de datos y la API, instala las dependencias en un volumen propio y ejecuta los tests; acepta los argumentos de `playwright test` (por ejemplo, `… run --rm playwright e2e/auth.spec.js` o `--repeat-each=3`). La segunda para la API y borra la base de datos. Si un test falla, su traza (`trace.zip`) queda en `Frontend/test-results/`; se abre arrastrándola a [trace.playwright.dev](https://trace.playwright.dev), que la lee en el navegador sin subirla a ningún sitio.

`compose.e2e.yml` es un proyecto aparte (`kudos-e2e`), con su propia red, y no publica puertos:

- **`db`:** `postgres:18-alpine` con la base de datos `kudos_e2e` en memoria (`tmpfs`). No toca las bases de datos de Sail (`kudos_db`, `testing`…).
- **`api`:** la imagen de Sail (`sail-8.5/app`, que existe si Sail se ha levantado alguna vez) con `Backend/` montado, como el usuario del host. Ejecuta `Backend/scripts/e2e-api.sh`.
- **`playwright`:** la imagen oficial `mcr.microsoft.com/playwright` con pnpm, en la red de la API (`network_mode: service:api`), así que usa las mismas direcciones que el CI. Su `node_modules` va en un volumen aparte del de `compose.yml`: los binarios de Alpine no sirven en Ubuntu. Usa el Node que trae la imagen (el 26 en la v1.66.0), no el 22 de `engines`: pnpm no lo rechaza porque `engine-strict` está desactivado (si se activa, este servicio tiene que instalar con `--config.engine-strict=false`). En el CI, los E2E corren con Node 22.

## 3. Piezas

- **`Backend/scripts/e2e-api.sh`:** rehace la base de datos con `migrate:fresh --seed --seeder=E2eSeeder` y sirve la API en `0.0.0.0:8000` con el servidor integrado de PHP. Se niega a ejecutarse si `DB_DATABASE` no es `kudos_e2e` y, antes de migrar, si la base de datos de la conexión por defecto que Laravel ha cargado de verdad (con `artisan tinker`) tampoco lo es. Sin `APP_KEY`, genera una de usar y tirar. No usa `artisan serve`: ese comando arranca el servidor solo con unas pocas variables de entorno y el resto saldría del `.env` (en local, la base de datos de desarrollo).
- **`Database\Seeders\E2eSeeder`:** categorías, permisos, roles y dos ítems con ID fijo (`E2eSeeder::VOTE_ITEM_ID`, el único de series, y `E2eSeeder::LIST_ITEM_ID`, de películas), con descripción y fecha para superar el umbral de calidad de la cola. No crea usuarios: cada test registra el suyo por la API (`registerUser`) o por el formulario, así los tests no comparten votos ni listas y un reintento empieza de cero. No se ejecuta en producción. Lo cubre `tests/Feature/Seeders/E2eSeederTest.php`.
- **`Frontend/playwright.config.js`:** Chromium de escritorio, `es-ES`, traza solo de los tests que fallan (`retain-on-failure`). En el CI, un reintento y dos *workers*. El `webServer` compila la SPA en `dist-e2e/` (no pisa `dist/`) con `VITE_API_URL=http://127.0.0.1:8000/api` y la sirve con `vite preview` en `127.0.0.1:4174`. `E2E_API_URL` cambia la dirección de la API.
- **`Frontend/e2e/support/`:** `env.js` (direcciones e IDs sembrados) y `fixtures.js` (el `test` de los E2E, `registerUser`, `apiSession`, `login`, con `{ remember: true }` para marcar «Recordarme», y `userMenuButton`). `apiSession` abre una sesión de otra cuenta en el `request` del test como lo hace la SPA (desde su origen, con `/sanctum/csrf-cookie` y `X-XSRF-TOKEN`) y devuelve `post` para escribir con ella. El `test` propio corta cualquier petición del navegador que no vaya a la SPA o a la API y cierra la recompensa diaria cuando tapa lo que hay que pulsar (`page.addLocatorHandler`): se abre sola en el primer inicio de sesión del día.

## 4. Entorno de la API

Las variables van en `compose.e2e.yml` (`x-api-env`) y en el `env` del job del CI; mandan sobre el `.env`:

| Variable | Valor | Por qué |
|---|---|---|
| `APP_ENV` | `e2e` | Ni `local` ni `production`: sin `isLocal()` ni HTTPS forzado |
| `DB_DATABASE` | `kudos_e2e` | La única que acepta `e2e-api.sh` |
| `CACHE_STORE` | `database` | La caché y el limitador viven en `kudos_e2e` y se borran con ella; no hace falta Redis |
| `MAIL_MAILER`, `QUEUE_CONNECTION` | `array`, `sync` | Ni correos reales ni procesos aparte |
| `SESSION_DRIVER` | `database` | La SPA se autentica con la cookie de sesión de Sanctum ([ADR 0007](../adr/0007-cookie-sanctum.md)) y la sesión tiene que durar entre peticiones; vive en `kudos_e2e`, como en producción |
| `SANCTUM_STATEFUL_DOMAINS` | `127.0.0.1:4174` | La SPA de `vite preview` es *stateful*: sus peticiones usan la sesión y pasan por el CSRF. En local pisa el valor del `.env` de desarrollo |
| `AUTH_EMAIL_VERIFICATION` | `false` | Las cuentas nacen verificadas y el alta lleva al login |
| `KUDOS_AUTH_PER_MINUTE` | `120` | Cada test con sesión hace dos peticiones al limitador `auth` (alta e inicio de sesión) desde la misma IP: la suite entera pasa de 60 en menos de un minuto, y con el valor por defecto (6) no caben ni tres tests y sus reintentos |
| `FRONTEND_URL` | `http://127.0.0.1:4174` | CORS para la SPA de `vite preview` |
| `HTTPS_PROXY`, `HTTP_PROXY` y sus versiones en minúsculas | `http://127.0.0.1:9` | Un proxy que no existe: cualquier petición HTTP o HTTPS que se escape hacia una API externa falla en lugar de salir (R4). Van en mayúsculas y en minúsculas porque hay clientes que solo leen unas u otras; `NO_PROXY`/`no_proxy` (`127.0.0.1,localhost`) dejan pasar las peticiones a la propia API. En el CI va solo en el paso que levanta la API: Composer, pnpm y la descarga de Chromium también lo usarían |
| `TMDB_API_TOKEN`, `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET` | vacías (solo en local) | Para no leer las del `.env` de desarrollo. En el CI no hay `.env` |

## 5. CI

El job `e2e` de `.github/workflows/tests.yml` se ejecuta en cada PR, con un servicio `postgres:18-alpine` (`kudos_e2e`): instala PHP 8.5 y las dependencias de Composer, lanza `e2e-api.sh` en segundo plano y espera a `/up`, instala pnpm, las dependencias y Chromium (`playwright install --with-deps --only-shell chromium`) y ejecuta `pnpm test:e2e`. Si falla, sube como artefacto `e2e-trazas` (7 días) la carpeta `Frontend/test-results/` con las trazas y el log de la API. Debe tardar menos de 5 minutos; el límite del job es de 10 para que un cuelgue no bloquee el runner.

## 6. Mantenimiento

- **Actualizar Playwright:** la versión de `@playwright/test` en `package.json` y la de la imagen en `compose.e2e.yml` (`FROM` y `image`) tienen que coincidir: la imagen trae los navegadores de esa versión.
- **Un test nuevo:** usa `test` y `expect` de `./support/fixtures.js`, no los de `@playwright/test`, y una cuenta propia (`registerUser`). Localiza por rol y nombre accesible, como lo haría un lector de pantalla. Si necesita datos, añádelos a `E2eSeeder` con ID fijo y a `env.js`.
- **Un flujo que cambia de textos o de pasos** rompe su test: actualízalo en el mismo PR.

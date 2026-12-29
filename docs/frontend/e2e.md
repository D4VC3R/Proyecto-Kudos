# Frontend: tests E2E (Playwright)

Comprueban de punta a punta, con un navegador de verdad, que los flujos críticos siguen funcionando: la SPA compilada contra la API de Laravel con PostgreSQL. No buscan cubrirlo todo ni comparar capturas.

## 1. Qué cubren

Un archivo por flujo en `Frontend/e2e/`, en carpetas por función. El detalle está en los títulos: `… run --rm playwright --list` los enseña todos.

| Carpeta | Flujos |
|---|---|
| `auth/` | Registro, inicio y cierre de sesión, «Recordarme», recuperar la cuenta, cookie CSRF, formularios de cuenta y onboarding |
| `votes/` | «Descubrir», el dial, votar desde la ficha y desde «Mis votos», la *wishlist*, importar notas y el aviso de kudos con «Tus kudos» |
| `catalog/` | Portada con «Completa tu Kudos», «Explorar» y sus filtros, la búsqueda de títulos y de personas, el ranking de una categoría y sus curiosidades, elegir las plataformas propias, la ficha con su galería, los lugares de interés y el clima de un destino, su tráiler, dónde verla y sus relaciones con otros ítems (con axe en claro y oscuro) y sus comentarios, el reparto y la página de cada persona, propuestas y administración |
| `social/` | Comparaciones, «Almas gemelas», conexiones, chat, recomendaciones, «Qué vemos juntos», «Qué opinan los tuyos», ADN, estadísticas, «Ajustes», avisos *push*, listas, perfil público, seguir y bloquear, el ranking de personas y sus curiosidades, y los niveles e insignias |
| `ui/` | Lo común a todas las páginas: navegación, scroll y foco, `Modal`, desplegables, movimiento reducido, modo oscuro y la aplicación instalable (instalación y página sin conexión), y «Cómo funciona» |

Lo que buscaría en servicios externos (importar notas) y los rankings de personas y de una categoría, que cambian con las cuentas y los votos de los demás tests, se simulan con `page.route`. De los avisos *push* se simulan también el permiso y la suscripción del navegador; lo que enseña el *service worker* se comprueba en `tests/config/pwa.test.js`, porque el Chromium de los tests no permite notificaciones. La API y la SPA están en `127.0.0.1` con distinto puerto: mismo *site*, como en producción, pero sin subdominios, así que `SESSION_DOMAIN` no se prueba aquí.

## 2. Cómo se ejecutan en local

En el host no hay Node: todo va en Docker. Desde `Frontend/`:

```bash
docker compose -f compose.e2e.yml run --rm playwright
docker compose -f compose.e2e.yml down
```

La primera orden levanta la base de datos y la API, instala las dependencias en un volumen propio y ejecuta los tests; acepta los argumentos de `playwright test` (por ejemplo, `… run --rm playwright e2e/auth/auth.spec.js` o `--repeat-each=3`). La segunda para la API y borra la base de datos.

- **La suite entera, dos veces:** ejecuta el `down` entre una y otra. Con las cuentas de la anterior, los tests de «Almas gemelas» no encuentran a la suya en la primera página.
- **Si un test falla,** su traza (`trace.zip`) queda en `Frontend/test-results/`. Se abre arrastrándola a [trace.playwright.dev](https://trace.playwright.dev), que la lee en el navegador sin subirla a ningún sitio.

`compose.e2e.yml` es un proyecto aparte (`kudos-e2e`), con su propia red y sin puertos publicados. La base de datos va en memoria y no toca las de Sail. La API usa la imagen de Sail (`sail-8.5/app`, que existe si Sail se ha levantado alguna vez).

## 3. Piezas

- **`Backend/scripts/e2e-api.sh`:** rehace la base de datos y sirve la API. Se niega a ejecutarse si la base de datos no es `kudos_e2e`.
- **`Database\Seeders\E2eSeeder`:** categorías, roles, una cuenta con correo y una administradora, que ningún test debe modificar, diez ítems con ID fijo y una persona con página, repetidos en `e2e/support/env.js`. Lo cubre `tests/Feature/Site/E2eSeederTest.php`.
- **`Frontend/playwright.config.js`:** compila la SPA en `dist-e2e/`, sin pisar `dist/`, y la sirve contra esa API. El navegador no encuentra ningún otro host. No se corta con `context.route`, que a veces hace fallar un test que termina con peticiones en curso.
- **`Frontend/e2e/support/fixtures.js`:** el `test` de los E2E y lo que comparten los specs.

## 4. Entorno de la API

Los valores fijos, con su porqué, están en `Backend/scripts/e2e-api.sh`, que usan `compose.e2e.yml` y el CI. Cada uno añade lo suyo:

- **La conexión con la base de datos.** El nombre llega de fuera a propósito: es la protección del script contra borrar otra.
- **Un proxy que no existe,** para que falle cualquier petición a una API externa (R4). En el CI va solo en el paso que levanta la API: Composer, pnpm y la descarga de Chromium también lo usarían.
- **Las claves de las APIs externas y las de los avisos *push*, vacías,** solo en local, para no leer las del `.env` de desarrollo.

## 5. CI

El job `e2e` de `.github/workflows/tests.yml` se ejecuta en cada PR. Si falla, sube como artefacto `e2e-trazas` (7 días) las trazas y el log de la API. Su límite es de 10 minutos, para que un cuelgue no bloquee el runner. Van 4 tests a la vez, en local y en el CI: con 4 la suite tarda en local 1 min 21 s; con 3, 1 min 41 s, y con 2, 2 min 19 s (diciembre de 2026).

## 6. Mantenimiento

- **Actualizar Playwright:** la versión de `@playwright/test` en `package.json` y la de la imagen en `compose.e2e.yml` (`FROM` y `image`) tienen que coincidir: la imagen trae los navegadores de esa versión.
- **Un test nuevo:**
  - usa `test` y `expect` de `support/fixtures.js`, no los de `@playwright/test`, y una cuenta propia (`registerUser` o, si tiene que ser afín a otra, `createVoter`): así los tests no comparten votos ni listas y un reintento empieza de cero;
  - entra con `login`, que abre la sesión por la API. El formulario (`submitLogin`) es solo para los tests que lo prueban;
  - para otra persona en el navegador, `openPage` o `connectPeople`, que se cierran solas, nunca `browser.newContext()`;
  - localiza por rol y nombre accesible, como lo haría un lector de pantalla;
  - para cambiar una respuesta de la API, `patchJson`, y para simular imágenes, `mockImages`;
  - si necesita datos, añádelos a `E2eSeeder` con ID fijo y a `env.js`.
- **Un flujo que cambia de textos o de pasos** rompe su test: actualízalo en el mismo PR.

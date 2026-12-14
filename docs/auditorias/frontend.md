# Auditoría del frontend

Diagnóstico del frontend (`Frontend/`) frente a los estándares actuales de la plataforma web, hecho el 11 de diciembre de 2026 sobre `main` (`b2c3e58`). No cambia código: de aquí salen las issues de la etapa 2 (§6).

- **Stack auditado:** React 18.3, React Router 7.18 en modo declarativo (`BrowserRouter`), Tailwind 3.4, Vite 6.4, framer-motion 12.40, react-leaflet 4.2, Zustand 5, React Query 5, react-hook-form 7 con Zod 4.
- **Fuente de las recomendaciones:** la skill `modern-web-guidance` (versión de guías `2026_12_03`). Para cada tema se ha buscado y leído la guía correspondiente; se citan por su identificador (`dialog`, `menu`, `forms`…).
- **Fuera de alcance:** el rendimiento de la transición a la ficha, las consultas del backend y las métricas web reales (LCP, INP y CLS medidos), que tienen su propia auditoría. Aquí solo se señala lo que se ve en el código.

## Índice

1. [Resumen](#1-resumen)
2. [Hallazgos por tema](#2-hallazgos-por-tema)
3. [Tamaño del bundle](#3-tamaño-del-bundle)
4. [Plan de actualización de dependencias](#4-plan-de-actualización-de-dependencias)
5. [Lo que ya está bien](#5-lo-que-ya-está-bien)
6. [Issues propuestas para la etapa 2](#6-issues-propuestas-para-la-etapa-2)

**Escala de esfuerzo:** S, menos de medio día; M, uno o dos días; L, más de dos días o con riesgo de regresiones visuales.

## 1. Resumen

- **Diálogos y menús reconstruidos a mano.** Todos los modales pasan por un único `Modal` hecho con `div role="dialog"`, trampa de foco propia, `react-remove-scroll` y framer-motion. El `<dialog>` nativo con `showModal()` da todo eso gratis. Es el cambio con mejor relación coste/beneficio porque hay un solo punto que tocar.
- **Formularios de cuenta sin `autocomplete`.** El inicio de sesión, el registro y el cambio de contraseña no indican `email`, `current-password` ni `new-password`: los gestores de contraseñas y el autorrelleno funcionan peor de lo que deberían.
- **Imágenes sin prioridad.** Las tarjetas de la primera fila de la portada se cargan en diferido (`loading="lazy"` por defecto) y el póster de la ficha no lleva `fetchpriority="high"`. El backend ya genera dos tamaños en WebP (400 y 1280 px), pero el frontend no usa `srcset`.
- **Chunk inicial pesado.** La primera carga descarga unos 817 kB de JavaScript (261 kB comprimidos). El chunk principal lleva Zod entero (82 kB) y casi todas las páginas públicas; framer-motion suma otros 137 kB.
- **Router declarativo.** `BrowserRouter` obliga a abrir las transiciones de vista a mano y no ofrece restauración del scroll; el router de datos resuelve las dos cosas.
- **Sin política de navegadores.** No hay `browserslist` ni un objetivo Baseline escrito, y varias recomendaciones (popover, `closedby`, Tailwind 4) dependen de esa decisión.

## 2. Hallazgos por tema

Cada hallazgo indica dónde está (ruta relativa a `Frontend/src/` salvo que se diga otra cosa), el patrón actual, el recomendado, el impacto y el esfuerzo.

### 2.1 Diálogos y modales

Guías consultadas: `dialog`, `light-dismiss-a-dialog`, `prevent-page-scroll-under-modal-dialog`, `animate-to-from-top-layer`.

Lo que recomiendan: usar `<dialog>` abierto con `showModal()`, que aporta la página inerte, la contención del foco, la capa superior, `::backdrop`, el cierre con `Esc` y con el gesto atrás, y la devolución del foco a quien lo abrió. Explícitamente: **no** añadir `role="dialog"`, `aria-modal`, una trampa de foco, `inert` ni un manejador de `Esc`; **no** bloquear el scroll con `overflow: hidden` o `position: fixed` en `html`/`body`, sino con `overscroll-behavior: contain` en `dialog:modal` y en `dialog::backdrop` (este último con `overflow: hidden`). El cierre al pulsar fuera se declara con `closedby="any"`, y las animaciones de entrada y salida van en CSS con `@starting-style`, `transition-behavior: allow-discrete` y `overlay`.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| D1 | `components/ui/Modal.jsx:25-82` | Overlay propio: `div fixed` con fondo `Fade`, `role="dialog"` y `aria-modal="true"` (`:40-41`) dentro de `AnimatePresence` | `<dialog>` con `showModal()` desde un efecto, `aria-labelledby` al título y `closedby="any"` (sin `closedby` en Safari solo se pierde el clic fuera; el `Esc` sigue funcionando) | Accesibilidad (la página de detrás no queda inerte: un lector de pantalla puede salir del modal con su cursor virtual), mantenimiento | M |
| D2 | `hooks/common/useDialogFocus.js:39-71` | Trampa de Tab, `Esc` y devolución del foco implementados a mano | Los da el navegador. Se mantiene solo la regla de no cerrar mientras `isBusy`, con un manejador de `cancel` que hace `preventDefault()` | Mantenimiento (74 líneas que se pueden borrar) | Incluido en D1 |
| D3 | `components/ui/Modal.jsx:34` | `react-remove-scroll` envuelve el panel | `overscroll-behavior: contain` en `dialog:modal` y `dialog::backdrop` | Peso del bundle (unos 10 kB entre `react-remove-scroll` y sus dependencias), mantenimiento | Incluido en D1 |
| D4 | `components/ui/Modal.jsx:29-36`, `components/animations/ModalTransition.jsx` | Entrada y salida animadas con framer-motion | CSS con `@starting-style`, `transition-behavior: allow-discrete` y `overlay` dentro de `prefers-reduced-motion: no-preference`. Donde no hay `overlay` (Firefox y Safari) la salida es instantánea, que es una degradación aceptable | Peso del bundle (quita una dependencia de framer-motion del camino crítico), rendimiento | Incluido en D1 |
| D5 | `components/ui/Modal.jsx:50` | El título es un `h3` | La guía pide `h1` como primer encabezado del diálogo, o al menos un nivel único y coherente | Accesibilidad (navegación por encabezados) | S |

Nota: `Modal` lo usan 16 archivos a través de la misma API (`isOpen`, `onClose`, `title`, `footer`, `isBusy`, `error`). La migración se puede hacer sin tocar a quien lo usa.

### 2.2 Popovers y menús

Guías consultadas: `menu`, `viewport-aware-dropdowns`, `navbar`.

Lo que recomiendan: cada desplegable es un `popover="auto"` colocado justo después de su botón, que lo abre con `commandfor` y `command="toggle-popover"`; el navegador gestiona el cierre al pulsar fuera, el `Esc` y la capa superior (no se recorta dentro de un contenedor con `overflow: hidden`). La navegación con flechas va con `focusgroup="menu"`, y la posición con *anchor positioning*. Distingue entre **menú** (flechas, `Inicio`/`Fin`, un solo tabulador) y **navegación** (enlaces que se recorren con Tab, sin `role="menu"`).

Estado en la plataforma según la guía: Popover es Baseline desde enero de 2025 y los *invoker commands* desde diciembre de 2025 (ambos *newly available*); *anchor positioning* no funciona en Firefox y `focusgroup` solo en Chrome y Edge. Hoy se pueden usar `popover` y `command`, pero el posicionamiento y las flechas siguen necesitando una alternativa.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| M1 | `hooks/common/useDismiss.js:10-28` | Oyentes globales de `mousedown` y `keydown` en `document` para cerrar al pulsar fuera y con `Esc` | `popover="auto"`: el *light dismiss* y el `Esc` son nativos, y pulsar el botón de nuevo lo cierra | Mantenimiento, accesibilidad (el `mousedown` no cubre el foco que sale con Tab: cada desplegable tiene que cerrarse a mano, como hace `UserMenu.jsx:65`) | M (junto con M2-M4) |
| M2 | `components/layout/UserMenu.jsx:54-87`, `:113`, `:125` | Menú con `role="menu"` y navegación con flechas propia; el panel es `absolute z-50` | Panel en `popover`; se puede mantener la navegación con flechas propia como alternativa a `focusgroup`. El `ThemePicker` incrustado debe quedar abierto al cambiar de tema, como pide la guía para los *pickers* de visualización | Accesibilidad, mantenimiento | Incluido en M1 |
| M3 | `components/reports/ReportMenu.jsx:31-33` | Menú `absolute z-20` dentro de tarjetas y comentarios | `popover`: al estar en la capa superior no lo recorta el `overflow` de la tarjeta ni compite por `z-index` | Accesibilidad, mantenimiento | Incluido en M1 |
| M4 | `components/layout/NotificationBell.jsx:42` | Panel `fixed` en móvil y `absolute` en escritorio, sin `role` de menú (correcto: es un panel, no un menú) | `popover` no modal con `aria-expanded` en el botón | Mantenimiento | Incluido en M1 |
| M5 | `components/layout/NavBarMobile.jsx:28-29`, `:48`, `hooks/common/useFocusTrap.js` | Menú móvil con trampa de foco propia y cierre con `useDismiss` | La guía `navbar` lo resuelve con un `popover` de navegación; no pide atrapar el foco (es navegación, no un modal) | Accesibilidad (atrapar el Tab en una navegación no modal sorprende), mantenimiento | S |

### 2.3 Formularios y validación

Guías consultadas: `forms`, `validate-input-after-interaction`, `accessible-error-announcement`, `autofill-sign-in-form`.

Lo que recomiendan: `autocomplete` con el dato esperado en cada campo (`email`, `username`, `current-password`, `new-password`), `autocorrect="off"`, `autocapitalize="none"` y `spellcheck="false"` en identificadores, `enterkeyhint` en móvil, `required` visible y programático, `aria-invalid` y `aria-describedby` hacia el error, validar al salir del campo o al enviar (nunca en cada pulsación), y llevar el foco al primer campo inválido cuando falla el envío. No desactivar el botón para impedir la validación, sí después de un envío válido.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| F1 | `components/auth/LoginForm.jsx:41-58` | Email y contraseña sin `autocomplete` | `autocomplete="email"` (o `username`) y `autocomplete="current-password"`, que la guía de inicio de sesión marca como obligatorio | Accesibilidad, usabilidad (gestores de contraseñas y autorrelleno) | S |
| F2 | `components/auth/RegisterForm.jsx:51`, `:61`, `:71`; `pages/auth/ResetPasswordPage.jsx:62`, `:72`; `pages/auth/ForgotPasswordPage.jsx:44` | Sin `autocomplete` | `email` y `new-password` (el navegador puede proponer una contraseña segura) | Usabilidad, seguridad | S |
| F3 | `components/profile/ProfileEditForm.jsx:112` | `autoComplete="off"` en el nombre de usuario | `autocomplete="username"` con `autocorrect="off"`, `autocapitalize="none"` y `spellcheck="false"` | Usabilidad | S |
| F4 | `components/auth/LoginForm.jsx:40` (y el resto de formularios con Zod) | Sin `noValidate`: en un `type="email"` mal escrito aparece la burbuja nativa del navegador en vez del mensaje de Zod, y después el de Zod | Decidir una sola fuente de mensajes: `noValidate` y dejar que react-hook-form lleve el foco al primer error (ya lo hace con `shouldFocusError`), o validación nativa con `setCustomValidity` | Accesibilidad (mensajes inconsistentes), mantenimiento | S |
| F5 | `components/auth/LoginForm.jsx:48`, `:58` | Los campos se desactivan (`disabled`) mientras se envía | La guía recomienda desactivar solo el botón tras un envío válido; `disabled` saca los campos del orden de tabulación y el foco se pierde | Accesibilidad | S |
| F6 | `components/ui/Input.jsx:54` | El mensaje de error se enlaza con `aria-describedby` y `aria-invalid`, pero no se anuncia si el error aparece sin que el foco vuelva al campo | Una región `aria-live="polite"` por página para los errores que aparecen al salir de un campo, como pide `accessible-error-announcement` | Accesibilidad | S |

Nota: `react-hook-form` se usa en su modo por defecto (valida al enviar y después en cada cambio), que encaja con la tabla de tiempos de la guía salvo en que, tras el primer envío, revalida en cada pulsación. `mode: 'onTouched'` lo alinearía del todo; no es urgente.

### 2.4 Imágenes y LCP

Guías consultadas: `optimize-image-priority`, `performance` (secciones de LCP e imágenes).

Lo que recomiendan: `fetchpriority="high"` en la imagen candidata a LCP (una o dos como máximo), nunca `loading="lazy"` en lo que está en la primera pantalla, `width` y `height` para reservar el hueco, y `srcset` con `sizes` para no descargar la imagen grande en móvil. En una SPA el LCP no está en el HTML inicial, así que la prioridad explícita importa todavía más.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| I1 | `components/ui/StorageImage.jsx:5`, `components/items/ItemCard.jsx:26-30` | Todas las imágenes son `loading="lazy"` por defecto, incluidas las tarjetas de la primera fila de la portada, de la categoría y de la exploración | Las primeras tarjetas visibles (las 4-6 primeras de la primera fila) con `loading="eager"`, y la primera con `fetchpriority="high"` | Rendimiento (LCP de la portada y de las páginas de catálogo) | S |
| I2 | `components/items/ItemDetailPoster.jsx:43-47` | El póster de la ficha es `loading="eager"` pero sin `fetchpriority` | `fetchpriority="high"`: es el LCP de la ficha | Rendimiento (LCP de la ficha) | S |
| I3 | `components/items/ItemCard.jsx:18`, `Backend/app/Services/Media/MediaManager.php:33-34` | Las tarjetas piden siempre la variante `thumb` (400 px) y la ficha una sola URL; el backend ya genera `thumb` (400 px) y `banner` (1280 px) en WebP | `srcset="…-thumb.webp 400w, …-banner.webp 1280w"` con `sizes` según la rejilla; el contrato ya expone las dos rutas en la ficha, pero el listado solo expone `thumb`, así que ampliarlo sería un cambio de contrato (solo se añade un campo) | Rendimiento (nitidez en pantallas de alta densidad sin bajar la versión grande en móvil) | M |
| I4 | `components/items/ItemDetailPoster.jsx:43-47` | La imagen de la ficha no declara `width`/`height`; el hueco lo reserva el contenedor con `aspect-poster` | Correcto en la práctica; añadir las dimensiones de `meta` cuando lleguen del backend | CLS (bajo) | S |

### 2.5 Transiciones de vista

Guías consultadas: `same-document-transitions`, `faster-spa-view-transitions`, `motion`.

Lo que recomiendan: envolver el cambio de estado en `document.startViewTransition`, dar nombre compartido solo a lo que el usuario sigue con la vista (el póster), quitar los nombres temporales al acabar, respetar `prefers-reduced-motion` y **mover el foco** tras la transición, porque la API no lo gestiona. Las View Transitions son Baseline (*newly available*) desde octubre de 2025.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| T1 | `hooks/common/posterTransition.js:12-35` (espera al póster) y `:44-62` (apertura de la transición), `main.jsx:13` | Como `BrowserRouter` no admite `viewTransition`, la transición del póster se abre a mano: se cancela el clic, se navega dentro de `startViewTransition` y se espera al póster nuevo con un `MutationObserver` y un tope de 800 ms | Con el router de datos, `<Link viewTransition>` y `useViewTransitionState`; el *loader* de la ficha puede tener los datos antes de la captura y sobra la espera | Mantenimiento, rendimiento (de esto se ocupa la auditoría de rendimiento; aquí solo se anota que depende del router) | Incluido en la migración del router (§4.4) |
| T2 | `hooks/common/themeTransition.js:24-62`, `index.css:207-212` | Cambio de tema con `startViewTransition`, `flushSync` y círculo animado con la API de animaciones web; respeta `prefers-reduced-motion` y quita los atributos temporales al acabar | Ya sigue la guía | — | — |
| T3 | `App.jsx:45`, `pages/ItemDetailPage.jsx:27` | Tras navegar, el foco se queda en el enlace pulsado y el scroll solo vuelve arriba en la ficha | Restaurar el scroll en todas las rutas (`<ScrollRestoration>` del router de datos) y llevar el foco a `#contenido` o al `h1` de la página nueva | Accesibilidad (un lector de pantalla no se entera del cambio de página), usabilidad | S |

### 2.6 `content-visibility`

Guías consultadas: `defer-rendering-heavy-content`, `performance` (sección de contención CSS).

Lo que recomiendan: `content-visibility: auto` con `contain-intrinsic-size: auto <estimación>` solo en bloques grandes y autónomos que estén **fuera** de la primera pantalla (filas de un *feed*, comentarios), nunca en lo visible al cargar ni en páginas pequeñas; y comprobar después que el teclado y los lectores de pantalla siguen llegando a todo. Es Baseline (*newly available*) desde septiembre de 2025.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| C1 | `pages/HomePage.jsx:72-86`, `components/home/HomeSection.jsx:6` | No se usa. La portada pinta todas las filas (ranking, novedades, mejor valorados, listas) aunque las últimas quedan muy por debajo | `content-visibility: auto` en las secciones a partir de la tercera, con `contain-intrinsic-size` calculado a partir de la altura de una fila de pósters | Rendimiento (render inicial de la portada) | S |
| C2 | `components/items/ItemGrid.jsx:9-11` | Las rejillas con *scroll* infinito (exploración, búsqueda, votos, deseados) crecen sin límite | `content-visibility: auto` por bloque de página cargada, no por tarjeta | Rendimiento (INP en listas largas) | S |

Antes de aplicar C1 y C2 conviene medir (lo cubre la auditoría de rendimiento): en páginas pequeñas la guía avisa de que el beneficio es despreciable y puede provocar saltos.

### 2.7 Accesibilidad

Guías consultadas: `accessibility`, `motion`, `tabs`, `color`.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| A1 | `index.css:199-205` | Regla global: con `prefers-reduced-motion: reduce`, `transition: none !important` y `animation: none !important` en `*` | La guía `motion` desaconseja anular el movimiento de forma global: decidir por componente, con `@media (prefers-reduced-motion: no-preference)` para lo que sobra y `reduce` para lo que solo cambia de parámetros. La regla global también quita transiciones que no son movimiento (color, opacidad), que la guía pide conservar | Accesibilidad, mantenimiento | M |
| A2 | `components/layout/headerStyles.js:2` y unos 18 archivos con `focus-visible:outline-none focus-visible:ring-2` | El anillo de foco es un `box-shadow`. Hoy funciona en modo de alto contraste porque el `outline-none` de Tailwind 3 deja un contorno transparente | La guía prefiere `outline` con `outline-offset`. **Riesgo con Tailwind 4:** allí `outline-none` pasa a quitar el contorno del todo (el comportamiento antiguo se llama `outline-hidden`), así que la migración debe renombrarlo o el foco desaparecerá en el modo de colores forzados | Accesibilidad | S (dentro de Tailwind 4) |
| A3 | `components/ui/Modal.jsx:40-46`, `components/layout/UserMenu.jsx:125` | ARIA propio donde hay HTML nativo (`role="dialog"`, menús) | Ver D1 y M1: la guía pide preferir el HTML nativo | Accesibilidad | Incluido en D1 y M1 |
| A4 | `App.jsx:35-45` | Enlace "Saltar al contenido" y `main` con `tabIndex={-1}` | Ya sigue la guía (§1, *skip links*) | — | — |

### 2.8 Tema oscuro

Guías consultadas: `dark-mode`, `dark-mode-toggle`, `color`.

Lo que recomiendan: declarar `<meta name="color-scheme" content="light dark">` en el `<head>`, `color-scheme` en `:root`, aplicar el tema guardado con un script en línea antes del primer pintado, escuchar el evento `change` de `prefers-color-scheme` y el `storage` de otras pestañas, y ofrecer siempre la vuelta a "Sistema". Sobre el control: la mayoría de los sitios no necesitan un interruptor fijo en la cabecera; si se ofrece, de dos estados en la cabecera y de tres en una superficie de ajustes.

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| O1 | `index.html:6` | Solo `theme-color`; falta `<meta name="color-scheme" content="light dark">` | Añadirla, y que el script en línea la ajuste al modo guardado. Sin ella, hasta que carga el CSS el lienzo y las barras de desplazamiento salen en claro aunque el tema sea oscuro | Accesibilidad visual (destello) | S |
| O2 | `index.html:9-26`, `hooks/common/useTheme.js:60-100`, `index.css:14`, `:46` | Script en línea antes del pintado, `color-scheme` en `:root` y `.dark`, oyentes de `change` y `storage` | Ya sigue la guía | — | — |
| O3 | `components/layout/MainHeader.jsx:35`, `components/layout/UserMenu.jsx:137` | Interruptor de dos estados fijo en la cabecera (escritorio) y selector de tres estados en el menú de usuario | Coincide con lo que la guía acepta (dos estados en la cabecera, tres en ajustes). Que el interruptor siga visible es una decisión de producto, no un defecto | — | — |

### 2.9 Transversal

| # | Dónde | Patrón actual | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| X1 | `package.json`, `vite.config.js` | No hay `browserslist` ni un objetivo de navegadores escrito; Vite 6 compila para su objetivo por defecto | Decidir un objetivo (por ejemplo, *Baseline Widely available* con mejoras progresivas para lo *newly available*) y documentarlo en `docs/frontend/arquitectura.md`. Las guías lo usan para decidir cuándo hace falta una alternativa | Mantenimiento (desbloquea D1, M1 y Tailwind 4) | S |

## 3. Tamaño del bundle

Salida de `docker compose run --rm kudos-frontend pnpm build` (Vite 6.4.6, 2635 módulos). Solo los *chunks* de más de 20 kB; el resto son páginas perezosas de menos de 7 kB.

| Chunk | Tamaño | Gzip | Cuándo se carga |
|---|---:|---:|---|
| `index-*.js` | 337,22 kB | 106,16 kB | Siempre |
| `vendor-utils-*.js` | 243,95 kB | 81,59 kB | Siempre |
| `vendor-react-*.js` | 182,38 kB | 60,15 kB | Siempre |
| `PlaceMap-*.js` | 153,99 kB | 45,13 kB | Solo en fichas de destinos (`React.lazy`) |
| `vendor-ui-*.js` | 53,10 kB | 13,46 kB | Siempre |
| `ProfilePage-*.js` | 24,04 kB | 7,37 kB | Perfil propio (`React.lazy`) |
| `index-*.css` | 48,47 kB | 10,10 kB | Siempre |
| `PlaceMap-*.css` | 15,04 kB | 6,38 kB | Con el mapa |

**Carga inicial:** 816,65 kB de JavaScript (261,36 kB comprimidos) y 48,47 kB de CSS. Las fuentes van aparte: con `unicode-range` el navegador solo baja los subconjuntos que usa (Inter latin, 72,9 kB, y Fraunces latin, 67,3 kB, en una página en español).

**Qué pesa más.** Atribución por paquete a partir de los *source maps* (bytes minificados, sin comprimir):

| Chunk | Contenido |
|---|---|
| `index` (329 KiB) | Código de Kudos 171,9 KiB · `zod` 82,5 KiB · `tailwind-merge` 27,6 KiB · `react-hook-form` 25,2 KiB · `react-remove-scroll` y dependencias ~10 KiB · `@hookform/resolvers` 3,4 KiB · `zustand` 2,6 KiB |
| `vendor-utils` (238 KiB) | `motion-dom` 94,2 KiB · `axios` 58,1 KiB · `framer-motion` 41,3 KiB · `@tanstack/query-core` 38,5 KiB · `@tanstack/react-query` 2,7 KiB |
| `vendor-react` (178 KiB) | `react-dom` 127,3 KiB · `react-router` 39,4 KiB · `react` 6,6 KiB · `scheduler` 3,8 KiB |
| `PlaceMap` (150 KiB) | `leaflet` 145,9 KiB · `react-leaflet` y `@react-leaflet/core` 3,6 KiB |
| `vendor-ui` (52 KiB) | `lucide-react` 38,8 KiB · `react-hot-toast` 10,2 KiB · `goober` 2,2 KiB |

Conclusiones:

- **framer-motion (unos 137 KiB)** es la dependencia más pesada del camino crítico. Lo que necesita JavaScript de verdad es poco (§4.6); el resto se hace en CSS, y lo que quede puede cargarse con `LazyMotion`.
- **Zod (82,5 KiB)** está en el chunk principal por un solo camino: `routes/routes.jsx:17` importa `NewProposalPage` de forma directa, y su formulario (`components/proposals/NewProposalForm.jsx:4`) importa `lib/schemas.js`, que trae Zod entero (`lib/schemas.js:1`). El resto de formularios con esquema (inicio de sesión, registro, perfil y recuperación de contraseña) ya van en páginas perezosas. La salida más barata es cargar `NewProposalPage` con `lazy`, como las demás páginas que solo usa quien ha iniciado sesión; no depende del router de datos. Además, Zod 4 ofrece `zod/mini`, con la misma validación y mucho menos peso, para los chunks de los formularios.
- **Páginas no perezosas.** `routes/routes.jsx:9-20` importa de forma directa once páginas (portada, votación, categoría, ranking, búsqueda, lista, perfil público, deseados, nueva propuesta, exploración y ficha): son la mayor parte de los 172 KiB de código propio del chunk principal. Con el router de datos, la propiedad `lazy` de cada ruta las separa sin `Suspense` manual.
- **`manualChunks`** (`vite.config.js:57-61`) fuerza `framer-motion`, `axios` y React Query a un chunk que se descarga siempre, aunque la página no anime nada. Al quitar framer-motion del camino crítico conviene revisar esta agrupación.
- **axios (58 KiB)** solo se usa como cliente HTTP con interceptores (`core/axiosClient.js`); `fetch` con un envoltorio propio lo sustituiría. Se anota, pero no se propone ahora: el ahorro es real y el riesgo (gestión de errores y CSRF) también.
- **Leaflet** ya está bien aislado: solo se descarga en las fichas de destinos.

## 4. Plan de actualización de dependencias

Versiones del registro de npm el 11 de diciembre de 2026 (`pnpm outdated` y `pnpm view`).

| Paquete | Actual | Objetivo propuesto | Última |
|---|---|---|---|
| `vite` | 6.4.6 | 7.3.8 | 8.4.2 |
| `@vitejs/plugin-react` | 4.7.0 | 4.7.0 (ya admite Vite 7; la 5.2.0 es opcional) | 6.3.1 (requiere Vite 8) |
| `react`, `react-dom` | 18.3.1 | 19.3.1 | 19.3.1 |
| `react-leaflet` | 4.2.1 | 5.0.0 | 5.0.0 |
| `react-router-dom` | 7.18.7 | `react-router` 7.x en modo datos | 8.5.4 |
| `framer-motion` | 12.40.0 | `motion` 12.x (misma versión, paquete nuevo) | 15.0.2 |
| `tailwindcss` | 3.4.19 | 4.3.5 | 4.3.5 |

### 4.1 Orden recomendado

1. **Política de navegadores** (X1). Sin ella no se puede decidir si Tailwind 4 o el popover necesitan alternativas.
2. **Vite 7**. Es solo herramienta y no toca el código de la aplicación; `@vitejs/plugin-react` puede quedarse en la 4.7.
3. **React 19 y react-leaflet 5**, juntos: react-leaflet 5 exige React 19 y react-leaflet 4 no lo admite.
4. **framer-motion → `motion`** con la misma versión mayor (cambio de importaciones), y después sustituir por CSS las animaciones simples.
5. **Router de datos.** Mejor después de React 19, para no depurar dos cambios de comportamiento a la vez; coordinarlo con la auditoría de rendimiento por la transición a la ficha.
6. **Tailwind 4**, al final y por separado: es el que más riesgo de regresión visual tiene y no depende de los anteriores.
7. **Fuera de este plan:** Vite 8, React Router 8, `motion` 13-15, `lucide-react` 1.x, ESLint 10 con `eslint-plugin-react-hooks` 7 y `@hookform/resolvers` 7. Se evaluaron aparte, una vez hechos los pasos anteriores (§4.7).

### 4.2 Vite 7

- **Cambios que afectan a Kudos:** exige Node `^20.19.0 || >=22.12.0`; el contenedor usa Node 22.23.3 (`node:22-alpine`) y el CI `node-version: 22`, así que basta con comprobar que la imagen del CI no es anterior a 22.12. El objetivo de compilación por defecto pasa a `baseline-widely-available` (Chrome 107, Safari 16, Firefox 104), lo que deja fuera navegadores que hoy funcionan. `@vitejs/plugin-react` 4.7.0, la instalada, ya declara `vite: ^4.2.0 || ^5.0.0 || ^6.0.0 || ^7.0.0` (`pnpm-lock.yaml`), así que no hace falta cambiarla; pasar a la 5 es opcional (la 5.2 admite también Vite 8). El *plugin* propio `spaAsAppHtml` (`vite.config.js:11-35`) solo usa *hooks* estables (`configResolved`, `closeBundle`, `configurePreviewServer`).
- **Riesgos:** bajos. Comprobar `pnpm build`, `pnpm preview` (la reescritura a `app.html`) y el despliegue en Vercel.

### 4.3 React 19 y react-leaflet 5

- **Cambios que afectan a Kudos:** no se usan las API retiradas (`ReactDOM.render`, `findDOMNode`, `propTypes`, `defaultProps` en funciones, *string refs*). `components/ui/Button.jsx:27` usa `React.forwardRef`, que sigue funcionando pero ya no hace falta (`ref` es una *prop*). `main.jsx` ya usa `createRoot`. En react-leaflet 5 la API de `MapContainer`, `TileLayer` y `CircleMarker` (`components/items/PlaceMap.jsx:2`) no cambia; lo que cambia es que exige React 19.
- **Dependencias a comprobar:** `react-remove-scroll` (desaparece si antes se migra el modal a `<dialog>`), `react-hot-toast`, `@tanstack/react-query`, `zustand` y `react-hook-form` declaran compatibilidad con React 19.
- **Oportunidades:** `useActionState` y `useFormStatus` para los formularios, y `ref` como *prop*. No hace falta adoptarlas en la misma issue.
- **Riesgos:** bajos o medios. Los efectos dobles de `StrictMode` y el nuevo tratamiento de errores en el *render* pueden destapar efectos sin limpieza; probar a mano votación, ficha con mapa, listas (reordenar) y modales.

### 4.4 Router de datos (`createBrowserRouter`, *loaders* y `viewTransition`)

- **Cambios que afectan a Kudos:** `main.jsx:13` (`BrowserRouter`) y `routes/routes.jsx:51` (`<Routes>`) pasan a un árbol de objetos con `createBrowserRouter` y `<RouterProvider>`. `App.jsx` se convierte en la ruta raíz con `<Outlet>`; la cabecera, el pie y los modales globales se quedan en ella. Los guardas (`routes/guards/*.jsx`) pueden seguir como rutas de *layout* o pasar a *loaders* que redirigen. `AppErrorBoundary` (`app/AppProviders.jsx:35`) se complementa con `errorElement` por ruta. Las páginas pasan a `lazy` en la definición de la ruta (§3). `posterTransition.js` se sustituye por `<Link viewTransition>` (T1) y el scroll por `<ScrollRestoration>` (T3).
- **Loaders con React Query:** el patrón es que el *loader* llame a `queryClient.ensureQueryData` y la página siga leyendo con `useQuery`, para no duplicar la caché. Conviene empezar por la ficha, que es donde la transición necesita los datos antes de pintar.
- **Riesgos:** medios. Es el cambio que más archivos toca (rutas, guardas, `App.jsx`, enlaces con `startPosterTransition`). Se puede hacer por fases: primero `createBrowserRouter` con los mismos componentes y sin *loaders*, y después los *loaders* y `viewTransition` ruta a ruta.

### 4.5 Tailwind 4

- **Configuración:** las 179 líneas de `tailwind.config.js` pasan a CSS con `@theme`; `@tailwind base/components/utilities` (`index.css:1-3`) a `@import "tailwindcss"`; `darkMode: 'class'` a `@custom-variant dark (&:where(.dark, .dark *))`. El *plugin* de PostCSS pasa a `@tailwindcss/vite` y sobran `autoprefixer` y `postcss.config.js`.
- **Colores:** los tokens se definen como canales RGB con `rgb(var(--color-x) / <alpha-value>)` (`tailwind.config.js:1`) para admitir opacidad (`bg-surface/60`). Tailwind 4 aplica la opacidad con `color-mix()`, así que los tokens pueden pasar a colores completos y las cuatro paletas de `index.css` deben revisarse una a una, en claro y en oscuro.
- **Utilidades que cambian de significado:** `outline-none` (19 usos) pasa a quitar el contorno del todo y debe renombrarse a `outline-hidden` (ver A2); `ring` sin número pasa de 3 px a 1 px; `border` sin color pasa a `currentColor`; la escala de `shadow`, `rounded` y `blur` se desplaza un paso (`rounded-sm` está redefinido en la configuración a 6 px, así que se conserva si se declara igual en `@theme`). La herramienta oficial `npx @tailwindcss/upgrade` hace la mayoría de los renombres, pero no la revisión visual.
- **Navegadores:** Tailwind 4 exige Safari 16.4, Chrome 111 y Firefox 128. Choca con X1 si se quiere dar soporte a navegadores más antiguos.
- **Herramientas propias:** `scripts/check-tailwind-classes.mjs` lee el CSS compilado de `dist/`, no la configuración, así que sigue sirviendo.
- **Riesgos:** altos en lo visual y bajos en lo funcional. Necesita revisar a mano las pantallas principales con las cuatro paletas y los dos modos.

### 4.6 framer-motion → `motion` o CSS

- **Paso 1, cambio de paquete:** `framer-motion` 12 y `motion` 12 son el mismo código; se cambia la dependencia y las importaciones de `'framer-motion'` a `'motion/react'` en los 20 archivos que la usan. Sin cambios de comportamiento.
- **Paso 2, CSS donde basta:** las animaciones de entrada y salida (`Fade`, `FadeUp`, `ModalTransition`, `StaggerGrid`, `StaggerItem`, `AnimatedItem`, `PopButton`) se hacen con transiciones CSS, `@starting-style` y retrasos calculados, dentro de `prefers-reduced-motion: no-preference` (guía `motion`). El `Modal` lo resuelve la migración a `<dialog>` (D4).
- **Lo que sigue necesitando JavaScript:** el reordenado de listas con arrastre (`Reorder` en `pages/MyListEditPage.jsx:75` y `components/lists/MyListEntryRow.jsx:26`), el gesto de deslizar en la votación (`components/votes/SwipeVoteCard.jsx:10-22`, con `useMotionValue` y `drag`) y las animaciones de recompensa (`components/ui/DailyRewardModal.jsx`, `RewardReveal`, `MysteryBox`). Para estas, `LazyMotion` con el paquete de funciones que necesite cada una (`domMax` para el arrastre), cargado solo en esas páginas.
- **`MotionConfig reducedMotion="user"`** (`app/AppProviders.jsx:34`) debe mantenerse mientras quede algo animado con `motion`.
- **Riesgos:** bajos en el paso 1; medios en el paso 2 por el aspecto de las animaciones, que hay que comparar a mano.

### 4.7 Siguientes versiones mayores

Evaluación del 14 de diciembre de 2026 sobre `main` (`cdc4b72`), con Vite 7, React 19, el router de datos, `motion` y Tailwind 4 ya integrados.

**Método.** Se han leído los cambios incompatibles en la guía oficial de cada paquete:
- la guía de migración de Vite 8;
- el CHANGELOG de `@vitejs/plugin-react`;
- el CHANGELOG de `react-router` 8.0.0 y `docs/upgrading/future.md`;
- el CHANGELOG de `motion`;
- *Lucide Version 1* y la migración de `lucide-react`;
- `migrate-to-10.0.0` de ESLint;
- el CHANGELOG de `eslint-plugin-react-hooks`;
- las notas de las versiones 6 y 7 de `@hookform/resolvers`.

Después se ha probado cada actualización por separado en una copia del frontend dentro del contenedor, sin tocar el repositorio. El tamaño es el de `dist/assets` en bytes, con el comprimido de `gzip -c`.

| Paquete | Instalada → última | Qué rompe en Kudos | Coste | ¿Compensa? |
|---|---|---|---|---|
| `vite` + `@vitejs/plugin-react` | 7.3.8 → 8.4.3 (probada la 8.4.2), y 4.7.0 → 6.3.1 | Falla el *build* (`manualChunks` en forma de objeto) y se pierden las licencias | S | Hecho: #302 |
| `react-router-dom` → `react-router` | 7.18.7 → 8.5.4 | Las importaciones de unos 76 archivos | S | No por ahora |
| `motion` | 12.40.0 → 15.0.2 | Nada; el chunk de `MotionScope` crece un 30 % | S | No por ahora |
| `lucide-react` | 0.511.0 → 1.91.0 | Nada | S | Sí: #304 |
| `eslint` | 9.39.5 → 10.17.0 | Nada en la configuración; `eslint-plugin-jsx-a11y` no lo admite | S | No hasta que `jsx-a11y` lo admita |
| `eslint-plugin-react-hooks` | 5.2.0 → 7.1.1 | Nada; las reglas del compilador dan 50 problemas nuevos (49 errores y 1 aviso) en 19 archivos | M | Sí: #305 |
| `@hookform/resolvers` | 5.9.2 → 7.0.16 | Nada (solo se usa el de Zod) | S | Sí: #306 |

**Vite 8 y `@vitejs/plugin-react` 6.** Vite cambia Rollup y esbuild por Rolldown y Oxc.
- **Qué rompe:**
  - Se retira la forma de objeto de `build.rollupOptions.output.manualChunks`, y con la configuración actual el *build* falla. El sustituto es `build.rolldownOptions.output.codeSplitting.groups`.
  - `esbuild.legalComments: 'inline'` se ignora, con un aviso, y el bundle pasa de 110 comentarios de licencia a ninguno. Se recuperan con `build.rolldownOptions.output.comments: { legal: true }`, probado: salen 111. `legalComments` de Rolldown está obsoleto y no los conserva.
  - La meta por defecto sube a Chrome 111, Firefox 114 y Safari 16.4. No afecta, porque `build.target` está escrito a mano (§6 de la arquitectura).
  - `@vitejs/plugin-react` 4.7 solo admite hasta Vite 7. La 6 exige Vite 8 y quita Babel, y Kudos no usa opciones de Babel.
  - `@tailwindcss/vite` 4.3.5 ya admite Vite 8. El *plugin* `spaAsAppHtml` sigue funcionando.
- **Tamaño, con `codeSplitting` y los mismos tres grupos.** Lo que se descarga al entrar baja de 216 a 196 kB comprimidos (−9 %):

  | Chunk | Vite 7 | Vite 8 |
  |---|---|---|
  | `index` | 210,7 kB (67,4 kB comprimidos) | 178,6 kB (54,5 kB comprimidos) |
  | `vendor-react` | 319,9 kB | 314,0 kB |
  | `vendor-ui` | 53,3 kB | 34,2 kB |
  | `vendor-utils` | 96,9 kB | 94,0 kB |

- **Riesgos:** el minificador de Oxc asume cosas distintas que esbuild. Hay que pasar los E2E y `measure.sh --compare main`.
- **Hallazgo aparte:** si el *build* falla, `closeBundle` de `spaAsAppHtml` intenta renombrar un `index.html` que no existe, y su `ENOENT` tapa el error real. Pasa también con Vite 7. Se arregla en #302.
- **Resultado de #302** (Vite 8.4.2; la 8.4.3 aún no cumplía la antigüedad mínima de pnpm):
  - **Grupos.** Un grupo de `codeSplitting` no arrastra lo que importa el paquete que captura, como hacía la forma de objeto de `manualChunks`: con solo `react-router-dom`, `react-router` (402 KiB sin minificar) y parte de `@tanstack/query-core` se quedaban en `index`. Por eso los grupos nombran también `scheduler`, `react-router` y `@tanstack/query-core`, y `tests/build/vite-config.test.js` lo comprueba.
  - **Tamaño.** Con eso los tres `vendor-*` quedan como en la prueba: `vendor-react` 315,6 kB, `vendor-utils` 94,0 kB y `vendor-ui` 51,7 kB. Rolldown, además, saca a *chunks* propios lo que `index` comparte con las páginas perezosas (`tailwind-merge`, `axiosClient`, `clsx`…), y `app.html` los pedía igual con `modulepreload`: 11 archivos en la carga inicial. Un último grupo, `{ name: 'app', tags: ['$initial'] }`, los devuelve a `index` (215,1 kB, 66,4 kB comprimidos). Contando todo el JS de `app.html`, la carga inicial pasa de 4 archivos y 216,4 kB comprimidos a 5 archivos (`index`, `rolldown-runtime` y los tres `vendor-*`) y 209,8 kB (−3 %), no −9 %: la prueba solo contaba `index` y los `vendor-*`.
  - **Licencias.** 111 comentarios `@license` en el bundle, frente a 110 con Vite 7.
  - **CSS.** Lo minifica Lightning CSS en lugar de esbuild: `index.css` pasa de 65,97 a 66,26 kB (13,10 y 13,08 kB comprimidos).
  - **`spaAsAppHtml`.** Vite 8 no pasa el error a `closeBundle`, así que el renombrado va en `writeBundle`, que solo se llama cuando el *build* escribe `dist/`.
  - **Medición.** Los E2E pasan y `measure.sh --compare main` en `/`, `/peliculas/explore` y `/peliculas` no cambia el CLS. El LCP en móvil baja entre 28 y 32 ms, y en escritorio cambia como mucho 4 ms, salvo en `/peliculas`, donde el elemento del LCP alterna entre el texto y la primera imagen en las dos ramas.

**React Router 8.**
- **Qué rompe:** desaparece `react-router-dom`. Todo se importa de `react-router`, salvo `RouterProvider`, que viene de `react-router/dom`.
- **Requisitos:** React 19.2.7 o superior (ya está en la 19.3) y Node 22.22 o superior. Todos los entornos usan la última 22.x, que hoy es la 22.23.
- **Lo que no afecta a Kudos:**
  - El resto de los cambios son del modo framework y del servidor: `meta`, las URL de datos con barra final, `getLoadContext` y la petición sin normalizar.
  - El middleware queda siempre activo, pero el único *loader* (`itemDetailLoader`) solo usa `params`.
- **Probado:** con el cambio de importaciones, el *build* pasa y `vendor-react` crece 9 kB (1,4 kB comprimidos).
- **No compensa por ahora:** no aporta nada a Kudos, la rama 7 sigue recibiendo parches (7.18.7, del 24 de noviembre de 2026) y `vendor-react`, que va en la carga inicial, crece 1,4 kB comprimidos. Se reevalúa cuando la rama 7 deje de recibir parches de seguridad o cuando otra dependencia exija la 8. Entonces conviene hacerlo después de Vite 8, para cambiar los grupos del *build* una sola vez.

**`motion` 13 a 15.**
- **Qué rompe:** en la 13 se quita la dependencia opcional de `@emotion/is-prop-valid`, que no se usa. En la 14 se quitan API internas. En la 15 los atributos SVG (`cx`, `r`, `strokeWidth`…) se escriben como estilos, y no se anima ningún SVG con `motion`. Además:
  - una opacidad 0 inicial se pinta como 0,001;
  - `AnimatePresence` pone `inert` a lo que sale, lo que mejora el foco.
- **Coste:** con `LazyMotion` y `domMax`, que hace falta por `Reorder` y el arrastre, el chunk perezoso `MotionScope` pasa de 124,0 kB (40,5 kB comprimidos) a 149,1 kB (52,5 kB comprimidos). La carga bajo demanda de `layout` y `drag` que anuncia la 15 no se nota con `domMax`.
- **No compensa por ahora:** pesa más y no aporta nada que Kudos necesite. La rama 12 no publica desde julio de 2026, pero `motion` solo queda en siete archivos perezosos. Se reevalúa si la 15 baja de tamaño o si se deja `Reorder`, que permitiría usar `domDrag`.

**`lucide-react` 1.x.**
- **Qué rompe:** se quitan los iconos de marca, y Kudos no usa ninguno.
- **Comprobado contra los tipos de la 1.91.0:** los 101 nombres que se importan siguen existiendo; los antiguos, como `AlertCircle` o `Loader2`, quedan como alias.
- **Accesibilidad:** `aria-hidden="true"` pasa a ser el valor por defecto si el icono no lleva `aria-label`, `title` ni `role`. Ningún icono de Kudos lleva esas tres, así que todos quedan ocultos, como ya hacían a mano 43 de los usos.
- **Tamaño:** `vendor-ui` baja de 53,3 a 41,2 kB, aunque comprimido sube de 13,4 a 14,5 kB (+1,1 kB en la carga inicial).
- **Por qué compensa:** la rama 0.x no publica desde el 4 de marzo de 2026 (0.577.0).

**ESLint 10.**
- **Qué rompe:** nada en la configuración de Kudos, que es plana, sin `eslint-env` y con reglas que no son del núcleo. Exige Node 20.19 o 22.13, o superior. Con la misma configuración, ESLint 10 da los mismos 20 avisos.
- **El freno:** `eslint-plugin-jsx-a11y` 6.10.2, su última versión, declara `eslint: ^3 … ^9`, así que pnpm avisa de la dependencia sin cumplir. Los PR que añaden ESLint 10 llevan abiertos desde febrero de 2026, y el repositorio no cambia desde enero.
- **No compensa:** no aporta nada a las reglas que usa Kudos. Se reevalúa cuando `jsx-a11y` publique una versión que lo admita.

**`eslint-plugin-react-hooks` 7.**
- **Qué rompe:** admite ESLint 9. Sus cambios incompatibles solo tocan los *presets*, y `eslint.config.js` activa las dos reglas a mano. Al actualizar sin tocar nada, salen los mismos 20 avisos.
- **Lo que aporta:** las reglas del compilador de React. Con las del *preset* `recommended` salen 50 problemas nuevos (49 errores y 1 aviso) en 19 archivos, y el CI fallaría:

  | Regla | Problemas |
  |---|---|
  | `refs` | 36 |
  | `set-state-in-effect` | 9 |
  | `static-components` | 4 |
  | `incompatible-library` | 1 |

  `GlobalSearch.jsx` tiene 16 y `Modal.jsx` 14.
- **Coste y orden:** la actualización es S; corregir o justificar los problemas es M. Conviene coordinarlo con #278, que rehace el modal.

**`@hookform/resolvers` 7.** Solo hay cambios incompatibles en los *resolvers* de Effect (en la 6) y TypeBox (en la 7). Kudos solo usa el de Zod, en seis formularios, y la 7.0.7 corrige la sobrecarga de Zod 4. El *build* pasa y el tamaño no cambia. La última 5.x, la 5.9.2 instalada, es del 17 de octubre de 2026, dos semanas antes de la 7.0.0.

## 5. Lo que ya está bien

- Un único componente `Modal` para todos los diálogos, con nombre accesible, `aria-describedby` opcional y bloqueo del cierre mientras se envía: la migración a `<dialog>` se hace en un solo sitio.
- Cambio de tema sin destello (script en línea antes del pintado), sincronizado entre pestañas y con el sistema, y con transición de vista que respeta el movimiento reducido.
- Enlace para saltar al contenido, `lang="es"`, `eslint-plugin-jsx-a11y` en el *lint*, pestañas con el patrón ARIA completo y navegación con flechas (`components/ui/Tabs.jsx`).
- Campos con etiqueta asociada, `aria-invalid` y `aria-describedby` hacia el error (`components/ui/Input.jsx:42-54`), y el foco al primer error al enviar gracias a react-hook-form.
- Las tarjetas declaran `width` y `height` y el póster de la ficha se carga sin diferir; las imágenes se sirven en WebP.
- Leaflet y las páginas de administración, perfil y autenticación ya se cargan de forma perezosa.

## 6. Issues propuestas para la etapa 2

Ordenadas por prioridad: primero lo que desbloquea a las demás y lo que da más con menos esfuerzo.

| Prioridad | Issue propuesta | Hallazgos | Esfuerzo | Depende de |
|---|---|---|---|---|
| 1 | **Frontend: política de navegadores y objetivo Baseline.** Decidir el objetivo (decisión del humano), documentarlo y fijarlo en `browserslist`/`build.target` | X1 | S | — |
| 2 | **Frontend: autocompletado y validación coherente en los formularios de cuenta.** `autocomplete`, `autocorrect`, `enterkeyhint`, una sola fuente de mensajes de error, no desactivar los campos al enviar y una región `aria-live` para los errores | F1-F6 | S | — |
| 3 | **Frontend: prioridad de carga de imágenes.** `fetchpriority="high"` en el póster de la ficha y en la primera tarjeta, `loading="eager"` en la primera fila | I1, I2 | S | — |
| 4 | **Frontend: `Modal` sobre `<dialog>` nativo.** `showModal()`, `closedby`, contención del scroll con `overscroll-behavior`, animación en CSS y título `h1`; se retiran `useDialogFocus` y `react-remove-scroll` | D1-D5, A3 | M | 1 |
| 5 | **Frontend: Vite 7** (sin cambiar `@vitejs/plugin-react`, que ya lo admite) | §4.2 | S | 1 |
| 6 | **Frontend: React 19 y react-leaflet 5** | §4.3 | M | 5 |
| 7 | **Frontend: scroll y foco al cambiar de página.** Volver arriba en cada navegación y llevar el foco al contenido; si se hace después de la 9, con `<ScrollRestoration>` | T3 | S | — |
| 8 | **Frontend: de framer-motion a `motion` y CSS.** Cambio de paquete, animaciones simples en CSS y `LazyMotion` para el arrastre y las recompensas; revisar `manualChunks` | §4.6, §3 | M | 4 |
| 9 | **Frontend: router de datos.** `createBrowserRouter`, rutas perezosas, *loaders* con React Query, `<Link viewTransition>` en lugar de `posterTransition.js` | T1, §4.4, §3 | L | 6; coordinar con la auditoría de rendimiento |
| 10 | **Frontend: desplegables sobre `popover`.** Menú de usuario, menú de denuncias, notificaciones y menú móvil, con la navegación con flechas propia como alternativa a `focusgroup` | M1-M5 | M | 1 |
| 11 | **Frontend: chunk inicial más ligero.** Cargar `NewProposalPage` con `lazy` (saca Zod del chunk inicial), `zod/mini` en los esquemas y revisar qué otras páginas pueden pasar a `lazy` con el router actual | §3 | S | — |
| 12 | **Frontend: imágenes adaptables con `srcset`.** Exponer `banner` en los listados (ampliación del contrato) y servir `thumb`/`banner` según el ancho | I3, I4 | M | — |
| 13 | **Frontend: movimiento reducido por componente.** Sustituir la regla global por decisiones por componente | A1 | M | 8 |
| 14 | **Frontend: `color-scheme` en el HTML y `content-visibility` en la portada y las rejillas largas**, tras medirlo | O1, C1, C2 | S | Medición de la auditoría de rendimiento |
| 15 | **Frontend: Tailwind 4.** Configuración en CSS, tokens de color, renombres (`outline-none` → `outline-hidden`) y revisión visual de las cuatro paletas | §4.5, A2 | L | 1 |
| 16 | **Frontend: evaluar las siguientes mayores.** Vite 8, React Router 8, `motion` 13+, `lucide-react` 1.x, ESLint 10 con `react-hooks` 7 y `@hookform/resolvers` 7. Hecha en §4.7, de donde salen #302 y #304-#306 | §4.1, §4.7 | S (evaluación) | 5, 6, 9 |

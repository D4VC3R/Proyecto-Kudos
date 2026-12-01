# Rediseño visual: plan y decisiones

Este documento recoge el plan por fases del rediseño visual del frontend y las respuestas del humano a las preguntas de la auditoría. El estado de partida está en [auditoria.md](auditoria.md) y las propuestas de estilo en [direcciones.md](direcciones.md).

**Restricciones del rediseño:**
- No cambia rutas ni funcionalidad, salvo para corregir fallos.
- No añade dependencias pesadas sin proponerlas antes.
- Mantiene o mejora la accesibilidad: contraste AA, foco visible y navegación con teclado.
- Los textos sí cambian (decisión 2).

## 1. Decisiones del humano

| # | Pregunta | Respuesta | Qué implica |
|---|---|---|---|
| 1 | Marca: ¿se puede tocar el logo y el nombre? | **Solo "Kudos"** | El nombre visible pasa a ser "Kudos" en `MainHeader`, `Footer`, el `<title>` de `index.html` y `MyStatsPage`. El repositorio y los enlaces a GitHub (`Proyecto-Kudos`) no cambian. Se interpreta que el logotipo se puede redibujar para encajar con la dirección elegida, conservando la estrella. |
| 2 | Textos de Kudos 1.0 y Title Case | **Se pueden corregir** | Hay una tarea de textos: mayúscula solo inicial ("Iniciar sesión"), fuera los restos de 1.0 ("Bienvenido a…", "Valora candidatos", el icono de mando) y un subtítulo de portada que cubra las cuatro categorías. Las descripciones de categoría viven en la base de datos: se cambian en el *seeder*, y llegan a producción con el *reset* de la F5-16. También se corrige la primera frase de `README.md`. |
| 3 | Modo oscuro | **Se incluye** | Tokens claros y oscuros desde RB-1, conmutador en la cabecera y un *script* en `index.html` que aplica el tema antes de pintar para evitar el parpadeo. Cada página se verifica en los dos modos. Se actualizan `vision.md` y `arquitectura.md` §3. |
| 4 | Admin | **Rediseño completo** | La página 13 pasa a esfuerzo L, con sus propias primitivas de tabla y de filtros. |
| 5 | Kudos y ranking | **Se mantienen destacados** | Los kudos tienen un color propio y un componente `KudosBadge`. El contador de la cabecera queda visible en todos los anchos, a 12 px como mínimo. El podio se rediseña sin perder protagonismo. |
| 6 | Pie y fechas | **El pie se queda; no hay fecha de entrega** | El autor, "Desarrollo de Aplicaciones Web · IES Paco Mollà", GitHub y las atribuciones se mantienen tal cual. El orden lo marca la calidad, no un plazo. |
| 7 | Dirección (R1) | **A, "Cuaderno"**, con la paleta **Azulejo** por defecto | Se quedan la maquetación, las fuentes y los componentes de A. Azulejo conserva el azul de la web anterior, en un cobalto más propio. |
| 8 | Otras paletas | **Elegibles por el usuario** | "Original", "Taquilla" y "Videoclub" quedan como temas opcionales, cada uno con su modo claro y oscuro. Se eligen en "Cambiar tema", dentro del menú de usuario. Detalle en RB-1 y RB-3. |

## 2. Flujo de trabajo

**Ramas, issues y PR:**
- Cada tarea trabaja en una rama `rediseno/RX-YY-…` creada desde `rediseno-fase-0`.
- Cada tarea tiene su issue, con la etiqueta `rediseno`.
- Cada tarea entra por PR contra `rediseno-fase-0` ([../guia-agentes.md](../guia-agentes.md) §4.1 y §4.2).
- Así, la fusión en `main` de la F5-16 incluye el rediseño.

**Tablero:**
- La **Fase R: rediseño visual** está en el tablero ([../roadmap/README.md](../roadmap/README.md)), con sus fichas en [../roadmap/fase-r-rediseno.md](../roadmap/fase-r-rediseno.md) y una issue por tarea (#52–#77). Va antes de F5-16, que depende de RD-01.
- Se añade RA-00, una herramienta de verificación visual (Playwright en Docker, sin dependencias nuevas), para que cada tarea se compruebe sin pasos manuales. Los IDs del tablero son `RA-0N`, `RB-0N`, `RC-NN` y `RD-01`; los de este plan (RA-1, RB-1, página n.º) se corresponden uno a uno.
- Con eso, `/ciclo-tareas` puede ejecutarla con su planificador, ejecutor, verificador e integrador.
- Las tareas de las fases b) y c) dependen de R1, que es una decisión del humano.

**Verificación de cada tarea:**
- `pnpm build` y `pnpm check:classes`.
- Capturas de Playwright a 360, 768 y 1440 px, en claro y en oscuro, comparadas con las de la auditoría (`docs/redesign/capturas/`, en local y fuera del repositorio).
- El barrido de contraste y el recorrido con Tab de la auditoría. Se guardan como *script* reutilizable que no añade dependencias, porque usa el contenedor del MCP de Playwright.

**Aviso de entorno:** después de tocar `tailwind.config.js`, reinicia el contenedor de Vite ([auditoria.md](auditoria.md), "Incidencia de entorno").

## 3. Plan por fases

Esfuerzo: **S** ≈ medio día · **M** ≈ 1–2 días · **L** ≈ 3 días o más.

### R0: guardar la auditoría (este PR)

Guarda en este directorio `auditoria.md`, `direcciones.md`, `plan.md` y las 113 capturas, convertidas a WebP (34 MB → 6,4 MB). También anota en `vision.md` y `arquitectura.md` que el modo oscuro entra en el rediseño.

### R1: maquetas (HUMANO elige)

- **Qué se hace:** HTML estático de las tres direcciones en `docs/redesign/mockups/`, con la portada, la ficha y votar, en móvil y escritorio, en claro y oscuro. Solo usa CSS y las fuentes en local; no toca la aplicación.
- **Qué decide el humano:** elige una dirección o una mezcla.
- **Esfuerzo:** M.
- **Paralelizable:** sí, con un subagente por dirección.
- **Estado:** hechas, en [mockups/index.html](mockups/index.html), con 36 capturas en [mockups/capturas/](mockups/capturas/).
- **Cómo abrirlas:** sírvelas por HTTP, porque Chrome bloquea las fuentes locales con `file://`. Ejecuta `python3 -m http.server 8766` dentro de `docs/redesign/mockups/` y abre `http://localhost:8766/`.
- **Qué se ha verificado con Playwright:**
  - Ningún error en consola.
  - Ningún desbordamiento horizontal de 360 a 1440 px.
  - Un `h1` por pantalla.
  - Contraste AA del texto en los dos modos.
  - Foco visible con Tab y "Saltar al contenido".
  - Los atajos de votar (S, N, 1–5 y Esc).
- **Datos inventados en las maquetas:** los otros dos usuarios del ranking de la semana y sus kudos.
- **Decisión:** dirección A con la paleta Azulejo por defecto y las otras tres como temas que el usuario puede elegir (§1, decisiones 7 y 8). El movimiento de la maqueta de variantes entra en el rediseño.

**Variantes de paleta de A** ([mockups/a-variantes.html](mockups/a-variantes.html)):
- Es la misma maqueta que A. El panel añade un selector de paleta, y "Original" deja comparar con la de A.
- **Paletas:** las tres dejan el papel crema, porque el crema con teja y serif es lo que recordaba a otras webs. Mantienen el dorado de los kudos.
  - **Azulejo:** cobalto sobre blanco frío, como la loza de Talavera o de Manises.
  - **Taquilla:** verde botella, como la entrada de un cine de barrio.
  - **Videoclub:** ciruela y fucsia de neón.
- **Qué cambia de color:** en las variantes, el acento firma los sellos de nota, los filetes de sección, los antetítulos y los iconos de categoría. El ranking pasa a ser una banda de color con un detalle propio de cada paleta:
  - Azulejo: una cenefa de rombos.
  - Taquilla: las muescas y el troquel de una entrada.
  - Videoclub: las franjas de una carátula de VHS.
- **Movimiento** (común a las tres; con `prefers-reduced-motion` desaparece):
  - Transición entre pantallas con la View Transitions API. El póster de la tarjeta pulsada se convierte en el de la ficha. En React Router 7 se activa con la prop `viewTransition` de `Link`, sin dependencias nuevas.
  - El cambio de tema se abre en círculo desde el botón pulsado.
  - Las tarjetas aparecen en cascada, y al pasar por encima se levantan con una sombra del color del acento.
  - En la ficha, el sello de la nota se "estampa" y las barras crecen.
  - Al votar, el contador de kudos de la cabecera da un salto y sale un "+2" flotando.
- **Verificado con Playwright** (4 paletas × 2 modos × 360, 768 y 1440 px × 3 pantallas):
  - Contraste del texto ≥ 4,5:1 en todas las combinaciones.
  - Ningún desbordamiento horizontal.
  - Un `h1` por pantalla.
  - Ningún error de JS.
  - Las transiciones y la animación de kudos se ejecutan.
- **Capturas:** 36 más en [mockups/capturas/](mockups/capturas/), con el nombre `a-{azulejo|taquilla|videoclub}-…`.

### a) Fallos funcionales

Van separados del rediseño, en ramas `rediseno/RA-…`. No dependen de R1 y pueden empezar en cuanto exista el tablero.

| Tarea | Fallos | Archivos | Esfuerzo |
|---|---|---|---|
| RA-1 | F4 y F9: menú móvil accesible y "Saltar al contenido" | `NavBar`, `NavBarMobile` y `App`; reutiliza `hooks/common/useDismiss` | S |
| RA-2 | F6 y F7: filtros con borde y etiquetas visibles | `SearchFilter`, `SelectFilter` y `CatalogImportPanel` | S |
| RA-3 | F5: no pedir ítems ni ranking hasta que exista la categoría | `hooks/pages/useCategoryPage.js` | S |
| RA-4 | F8: pluralización y nota vacía | `ItemDetailColumn` y una función nueva en `lib/formatters.js` | S |
| RA-5 | F10: investigar la posición en caso de empate | `UserInfo` o el backend (con Sail y tests sobre PostgreSQL) | S–M |

- F1, F2 y F3 son de *layout*: se corrigen dentro del rediseño de la ficha y de votar (páginas 3 y 4), para no hacer el trabajo dos veces.
- **Paralelizable:** RA-1 a RA-4 no comparten archivos, así que pueden ir a la vez, con subagentes en *worktrees*.

### b) Sistema de diseño

Va en serie, sin paralelizar, porque todo lo demás depende de esto.

**RB-1, tokens y tema (M).** Cambia `tailwind.config.js`, `src/index.css` e `index.html`.
- Colores semánticos como canales RGB, en claro (`:root`) y en oscuro (`.dark`): `canvas`, `surface`, `ink`, `ink-muted`, `line`, `line-strong`, `accent`, `accent-ink`, `success`, `warning`, `danger`, `info`, `kudos` y `cat-*`.
- Escala tipográfica: `display`, `h1`–`h3`, `body`, `small` y `caption`, este último de 12 px como mínimo.
- Radios `sm` (6), `md` (8), `lg` (12) y `full`; dos sombras; un `container` único; y el `ring` de foco.
- Fuentes de `@fontsource`. Es una dependencia ligera y se propone en el PR.
- **Temas (decisión 8):** hay dos ejes independientes, que juntos dan 8 combinaciones.
  - La paleta, en `data-palette` sobre `<html>`: `azulejo` (por defecto), `original`, `taquilla` y `videoclub`.
  - El modo: claro, oscuro o el del sistema, con la clase `.dark`.
- **Dónde viven los temas:** cada paleta es un bloque de variables en `src/index.css`, con canales RGB para claro y para oscuro, incluido el juego `band-*` de la banda. Los componentes solo usan tokens semánticos, así que añadir o quitar una paleta no toca ningún componente. La firma decorativa de cada paleta (cenefa, troquel o franjas) es una regla CSS bajo su `data-palette`.
- **Las cuatro paletas comparten maquetación:** "Original" también tiene banda en el ranking, para no tener que probar *layouts* distintos.
- **Hook `useTheme`:** expone `{ palette, mode, setPalette, setMode }`, aplica los atributos a `<html>` y guarda `{ palette, mode }` en `localStorage` (`kudos.theme`) dentro de un `try/catch`. Si no hay nada guardado, usa Azulejo y el modo del sistema. Escucha el evento `storage` para sincronizar las pestañas.
- **Sin parpadeo:** un *script* en línea en `index.html` aplica la paleta y el modo antes de pintar. Si algún día se añade una CSP, ese *script* se autoriza por *hash*.
- **`<meta name="theme-color">`:** se actualiza con el lienzo de la paleta activa.
- **Despliegue:** no le afecta, porque todo es CSS y JS del cliente. No hay dependencias nuevas ni backend, y el peso es de unos 2–3 KB más de CSS.
- **Pendiente para más adelante (no entra en RB-1):** guardar el tema en el perfil para que siga al usuario entre dispositivos. Requiere una migración y un campo en la API.
- Bloque `prefers-reduced-motion`.
- Los nombres de token actuales se mantienen como alias, para que nada se rompa mientras dura la migración, y se borra `logo.*`.
- Actualiza `docs/legal/cumplimiento.md` si cambia la fuente autoalojada declarada.

**RB-2, primitivas (M).**
- `Button` con la prop `as`, para usarlo también como `Link`, y las variantes `primary`, `secondary`, `ghost`, `danger` y `link`, con `focus-visible`. Así desaparecen los ~10 enlaces con aspecto de botón escritos a mano.
- `Input`, `Textarea`, `Select`, `Checkbox` y `Radio`, todos con un mismo estilo.
- `Badge`/`Chip`, `KudosBadge` y `Card` (dos variantes).
- `PageHeader`, que sustituye a `SectionHeader` y garantiza un `h1` por página.
- `Tabs`, para el perfil, el admin y el login.
- `Skeleton`, y una revisión de `FeedbackState`.
- Animaciones reducidas a `fade` y `fade-up`, con `useReducedMotion` en `components/animations/*`.

**RB-3, layout y marca (M).**
- `MainHeader`, con el logotipo redibujado, el nombre "Kudos", el conmutador de modo claro u oscuro y el contador de kudos.
- **"Cambiar tema" en el menú de usuario:**
  - Despliega un grupo de opciones (`menuitemradio`) con una muestra de color y el nombre de cada paleta, y debajo el modo (claro, oscuro o sistema).
  - Se maneja con el teclado (flechas, Intro y Esc).
  - El cambio usa la transición en círculo de la maqueta, salvo con `prefers-reduced-motion`.
  - Sin sesión no hay menú de usuario, así que el mismo selector va en el menú ☰ del móvil y en el pie.
- `NavBar`, con texto siempre visible desde `lg` y las opciones secundarias en un menú de usuario.
- `NavBarMobile`, con un panel que atrapa el foco.
- `Footer`, con las atribuciones intactas y legibles en los dos modos: los logos de TMDB, IGDB y OSM.
- Un ancho de página por tipo de página: lectura, contenido o panel.

### c) Rediseño página a página

Ordenado por prioridad, según cuánto se usa cada página y cuánto daño visual tiene. Todas se verifican en claro y en oscuro.

| # | Página | Componentes | Esfuerzo |
|---|---|---|---|
| 1 | Tarjeta de ítem (base de 7 páginas) | `ItemCard`, `ItemPlaceholder`, `AttributeChips`, `AddToListButton` | M |
| 2 | Portada | `HomeSection`, `HomeItemRow` (con flechas y pista de desplazamiento), `CategoryShortcuts`, `EditorialListCard` | M |
| 3 | Ficha (corrige F1 y F2) | `ItemDetailPage`, `ItemDetailColumn`, `ItemImage`, `ItemImageCredit`, `ItemAttribution`, `ItemPlaceMap`, `SimilarItemsRow`, `CommentBox`/`Comment` | L |
| 4 | Votar (corrige F3) | `VotePage`, `VoteKnowStep`, `VoteScoreLevels`, `VoteInterestStep`, `SwipeVoteCard`, `EmptyVoteState` | M |
| 5 | Categoría y Explorar | `CategoryPage`, `ActionMenu`/`ActionButton`, `InfiniteItemSlider`, `ui/ranking/*`, el podio de `constants.js`, `ExplorePage` | M |
| 6 | Buscar y buscador global | `SearchPage`, `GlobalSearch`, `CatalogImportPanel` | S |
| 7 | Listas | `ListPage`, `MyListsPage`, `MyListEditPage`, `lists/*`, `AddToListModal` | M |
| 8 | Wishlist y onboarding | `WishlistPage`, `WishlistItemCard`, `OnboardingPage`, `onboarding/*` | M |
| 9 | Perfil y perfil público | `ProfilePage` y sus pestañas, `profile/*`, `votes/MyVote*`, `proposals/*` | M |
| 10 | Autenticación | `AuthPage`, `LoginForm`, `RegisterForm`, Forgot, Reset y Verify | S |
| 11 | Ranking global | `RankingPage`, `UserRanking*` | S |
| 12 | Legal, 404, Forbidden y error | `LegalPageLayout`, `ErrorPage`, `ForbiddenPage`, `AppErrorBoundary` | S |
| 13 | Admin (8 subpáginas) | `AdminLayout`, `AdminNav`, `admin/*`, `admin/modals/*`, y las primitivas `DataTable` y `FilterBar` | L |
| 14 | Globales | `DailyRewardModal`, `MysteryBox`, `RewardReveal`, `NotificationBell`, `ReportMenu`/`ReportModal`, *toasts* | S |
| 15 | Textos (decisión 2) | Title Case → mayúscula inicial en toda la interfaz, restos de 1.0 y descripciones de categoría en el *seeder* (backend, con Sail) | S–M |

**Qué se puede paralelizar:**
- La página 1 va sola, porque es la base de las demás.
- Después pueden ir en paralelo estos grupos, cada página con su rama y su PR, con subagentes en *worktrees*: {2, 6}, {3}, {5}, {7, 8}, {9, 10, 11}, {12, 14} y {13}.
- La página 4 va después de la 3, porque comparten `ItemImage`.
- La 15 va al final, cuando las páginas ya están cerradas, para no provocar conflictos de texto.
- Los PR se fusionan de uno en uno en `rediseno-fase-0`, y cada rama se rebasa sobre la anterior antes de su PR.

### d) Revisión final (M, en serie)

- Repetir todas las capturas en claro y en oscuro y compararlas lado a lado con las de la auditoría.
- Barrido de contraste automático en todas las rutas, con las 4 paletas y los 2 modos (8 combinaciones). Las capturas completas se hacen con Azulejo en claro y en oscuro; las otras paletas se revisan por muestreo.
- Recorrido completo con Tab en cada plantilla.
- Comprobación a 360 px y con `prefers-reduced-motion`.
- `grep` de colores de paleta y de valores arbitrarios `-[`. El objetivo es 0, salvo casos justificados.
- Borrar los alias de tokens antiguos.
- Actualizar `docs/frontend/arquitectura.md` §3–4 y este plan con lo que se haya hecho.

**Hecho en RD-01:**
- `visual-check.sh --themes all` a 360, 768 y 1440 px sobre las rutas de la auditoría y las añadidas (la lista pública, el restablecer contraseña, el verificar correo, el perfil público, las pestañas del perfil, la administración, la campana, la recompensa diaria y el reporte), con sesión y sin ella: 1200 comprobaciones, 0 fallos (el 404 intencionado de `/listas/no-existe` y `/u/no-existe` se declara con `expectConsole`).
- Con `prefers-reduced-motion`: ninguna animación CSS ni de `framer-motion` en curso en la portada, la ficha, `/votar`, el ranking y el login, y el cambio de tema no abre ninguna transición de vista. `SectionHead` pasa a `flex-wrap`: en `/admin/lists/:id` a 360 px los botones ya no parten su texto.
- `grep` de colores de paleta y de `-[`: 0, salvo `text-white` del *placeholder* generativo, los hex de `ThemePicker` y `PlaceMap` y los valores de `tailwind.config.js`.
- Fuera los alias de tokens, la API antigua de `Button` (`lib/buttonStyles.js`), `SectionHeader`, `ItemImage` y el código de estilo sin uso.
- Capturas finales de Azulejo en claro y en oscuro, a 360, 768 y 1440 px, en WebP: `docs/redesign/capturas/final/` (198 archivos, 14,7 MB; en local y fuera del repositorio desde F5-26). Comparadas con las de la auditoría: se ven la tipografía serif, el póster 2:3, la banda del ranking con la cenefa, el selector de paleta y el modo oscuro, que la auditoría no tenía.
- `docs/frontend/arquitectura.md` §1, §3, §4 y §5 al día. Quedan para tareas aparte las rutas desconocidas (`/ruta-que-no-existe` la captura `/:categorySlug`) y el StrictMode de la recompensa diaria en desarrollo.

## 4. Preguntas

Las seis preguntas de la auditoría ya tienen respuesta (§1). La dirección es A, con Azulejo por defecto y otras tres paletas a elegir (decisiones 7 y 8). Queda un punto abierto:

- **Si el logotipo se redibuja** o solo cambia de color. Por ahora se interpreta que se puede redibujar (decisión 1).

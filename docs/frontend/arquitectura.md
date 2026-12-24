# Frontend: arquitectura

Decisiones, reglas y trampas de la SPA. No es un inventario: qué hay en cada carpeta, qué props acepta un componente o qué clave usa una consulta se lee en el código, que lleva sus porqués en los comentarios. Las rutas son relativas a `Frontend/src/` salvo que se diga otra cosa.

**Stack:** React 19 + Vite 8 (JSX, sin TypeScript), React Router 7 con router de datos, React Query 5 + axios, Zustand para la sesión, react-hook-form + zod 4, Tailwind 4, Leaflet y `motion` (solo en piezas perezosas). Las versiones, en `package.json`.

- **Node 22 y pnpm fijados** (`engines`: `22.x` y `packageManager`). Vercel lee `engines`: con una cota abierta compilaría y ejecutaría `api/` con la siguiente versión mayor de Node en cuanto saliera. Los E2E en local usan el Node de la imagen de Playwright ([e2e.md](e2e.md) §2).
- **`zod/mini`:** funciones sueltas (`z.string().check(z.minLength(…))`) para que el bundler deje fuera lo que no se usa. No trae mensajes por defecto: cada regla lleva el suyo.

**Despliegue:** Vercel, en `kudos.dcerdan.es`.

- El *build* publica la SPA como `dist/app.html`, no como `index.html`: Vercel sirve los archivos antes que las reescrituras, y con un `index.html` estático la regla de `/` nunca se aplicaría.
- **SEO:** los rastreadores (por *user-agent*, en `vercel.json`) reciben la portada, las categorías, las fichas, las listas y los perfiles públicos de la función `api/meta.js`, que devuelve la SPA con sus meta y su JSON-LD (`api/_lib/seo.js`). Una página pública nueva que se comparta o se indexe necesita su reescritura y su caso ahí. Los slugs de las categorías están fijados en `vercel.json`: una categoría nueva se añade a mano.
- **Imagen para compartir:** los perfiles que enseñan su ADN y los enlaces de comparación llevan una `og:image` de 1200 × 630 que dibuja `api/share-image.js` con `@napi-rs/canvas`. La vertical (1080 × 1920) la dibuja el navegador al pulsar el botón. Las dos salen del mismo código: `src/lib/share/shareImageContent.js` (qué dicen) y `src/lib/share/shareImage.js` (cómo se dibuja, con Canvas 2D). Reglas:
  - La `og:image` la ve cualquiera a quien le llegue el enlace, así que solo lleva lo que la API da sin sesión. Ninguna imagen lleva notas, carátulas ni avatares; la afinidad solo sale en la vertical, que comparte quien ya la ha visto.
  - El parámetro `v` de la URL es un resumen del contenido: si cambian los datos, cambia la URL y las redes piden la imagen nueva. La función no lo lee: dibuja siempre los datos actuales.
  - Se guarda un minuto en el CDN y sin `stale-while-revalidate`, para que al anular un enlace u ocultar el ADN deje de salir enseguida. Sin perfil público, sin ADN a la vista o con el enlace anulado, la función responde 404.
- **`noindex`:** lo llevan las listas no listadas y las fichas con menos de `INDEX_MIN_VOTES` votos, porque sin votos solo repiten la descripción de la fuente. El sitemap de la API deja fuera las mismas fichas con `seo.index.min_votes` (`Backend/config/seo.php`): los dos valores deben coincidir, y un test de `tests/seo/items.test.js` lo comprueba (se salta en el contenedor, que solo monta `Frontend/`; en el CI no).

**Vistas previas:** Vercel construye las de las ramas que cambian `Frontend/` en algún commit desde que salieron de `main`; el resto salen como «Canceled by Ignored Build Step». Lo decide `scripts/vercel-ignore-build.sh` (el `ignoreCommand` de `vercel.json`), que explica sus casos. Ante la duda construye, y en producción siempre: `main` no se publica con cada push, sino con el *deploy hook* ([infra/produccion.md](../infra/produccion.md) §7).

## 1. Estructura

Cada función de la aplicación tiene una carpeta en `features/` con todo lo suyo: páginas, hooks, consultas, mutaciones, componentes y funciones puras. Fuera queda lo que no es de ninguna.

| Carpeta | Qué va ahí |
|---|---|
| `features/<función>/` | Contenido: `home`, `items` (ficha, tarjetas y filas), `comments`, `categories` (categoría y Explorar), `search`, `discover` (la cola de votación), `votes` (nota y «Mis votos»), `wishlist`, `lists`, `proposals`, `imports`, `onboarding` y `ranking`.<br>Personas: `auth`, `profile`, `rewards`, `share` (imagen para compartir), `chat` (también recomendar), `comparison`, `connections` (también «ver juntos»), `follows`, `soulmates`, `moderation` (denunciar y bloquear), `notifications` y `legal`.<br>Administración: `admin`, dividida por secciones |
| `components/ui/` | Primitivas del sistema de diseño (§3): míralas antes de escribir un control nuevo. `popover/`, la lógica de los desplegables |
| `components/layout/` | Cabecera, navegación y pie; `search/`, el buscador, y `theme/`, el tema y la paleta |
| `hooks/` | Hooks sin dominio (filtros, foco, modales…) |
| `lib/` | Funciones puras sin dominio; `lib/share/`, lo que también importa `api/`, que corre en Node: sin JSX ni `lucide-react` |
| `app/`, `main.jsx` | Arranque, proveedores globales, `App` (la ruta raíz: cabecera, `<Outlet>`, pie y elementos globales) y el límite de errores |
| `core/` | El cliente de la API: `axiosClient`, `ApiError`, `queryClient` y el CSRF |
| `store/` | Zustand: la sesión, el chat y el ítem del modal «Añadir a una lista» |
| `styles/`, `index.css` | El tema (`theme.css`, `palettes.css`) y el CSS que no cabe en clases, un archivo por tema |
| `routes/` | El árbol de rutas y los guardas (rutas de *layout* sin `path`) |

**Dónde va un archivo nuevo:**

1. Si es de una función, en su carpeta, sea página, hook o componente. Si lo usan varias, en la que es su dueña; las demás lo importan de ahí.
2. A `components/ui/`, `hooks/` o `lib/` solo va lo que no sabe nada del dominio.
3. Las carpetas de `features/` son planas, sin `components/`, `hooks/` ni `pages/` dentro: el nombre ya lo dice (`XPage.jsx` es una página; `useXPage.js`, su lógica, que devuelve `{ state, actions }`; `useXQueries.js` y `useXMutations.js`, sus llamadas a la API). Una página que solo llama a su consulta o no tiene estado no necesita `useXPage`.
4. Se importa el archivo concreto, sin `index.js` que reexporte: metería páginas perezosas en el chunk inicial.

Las funciones puras llevan sus tests en `tests/lib/`, estén en `lib/` o en una función.

Fuera de `src/`: `api/` (función SEO de Vercel), `e2e/`, `tests/` (`node:test`) y `scripts/` ([README](../../Frontend/README.md#-scripts)).

- **Sesión.** La credencial es la cookie `httpOnly` de la API ([ADR 0007](../adr/0007-cookie-sanctum.md)); `localStorage['kudos_session']` solo guarda el `user`. `selectIsAuthenticated` mira si hay `user`, y un 401 lo limpia. `useSessionSync` lo refresca al arrancar.
- **Elementos globales.** `AddToListModal`, la recompensa diaria y el botón de subir se montan una vez, en `App.jsx`.
- **Leaflet** solo se importa en `PlaceMap.jsx`, que se carga con `React.lazy`.

## 2. Rutas

La lista está en `routes/routes.jsx`. Reglas:

- **Acceso:** público, invitado, con sesión o admin, según el guarda. `/verify-email` y `/password-reset/:token`, ya retiradas, llevan al inicio de sesión: hay enlaces antiguos.
- **El estado que se pueda compartir o recuperar va en la URL:** la pestaña de `/profile/:tab?`, los filtros por atributo de Explorar y la categoría de la *wishlist*. Cambiar un filtro usa `replace` (atrás vuelve a la página anterior); cambiar de pestaña, `push`.
- **Una página no depende de `location.state` para cargar sus datos:** tiene que sobrevivir a una recarga.
- **404:** una lista o un perfil privados dan la misma pantalla que uno inexistente, y un enlace de comparación anulado, la de uno que nunca existió. Una categoría inexistente se decide con `useCategories()`, que ya está en caché, y mientras se resuelve no se piden sus datos ni se pintan textos que dependan de ella.

**Carga diferida.** Las páginas de administración, legales, de autenticación y las que piden sesión son perezosas (`lazyPage`). Las públicas van en el chunk inicial: son por donde se entra, y perezosas su código se pediría después del principal y retrasaría la llamada a la API y el LCP. Una página perezosa que carga datos lleva `min-h-loading` en todos sus estados, para que el pie no salte.

**Loaders.** Solo la ficha tiene uno: lanza la consulta con `prefetchQuery` en cuanto empieza la navegación y no la retiene. La página sigue leyendo con `useItem`, que comparte la petición y la caché.

**Slugs reservados.** `/buscar` gana a `/:categorySlug` sin importar el orden, así que una categoría con el slug de una ruta de primer nivel quedaría inaccesible. **Al añadir una ruta de primer nivel, añádela a `reserved_slugs` en `Backend/config/catalog.php`.**

## 3. Estilos

- **Tokens.** Los colores son semánticos y están en el `@theme static` de `styles/theme.css` (`canvas`, `surface`, `ink`, `line`, `accent`, `kudos`…): 4 paletas (`azulejo`, la predeterminada, `original`, `taquilla` y `videoclub`) × claro y oscuro. No se usan colores fijos (`slate-*`, `bg-white`): no responden al tema. Los que quedan se migran al tocar su componente.
- **`accent` no es el color de los kudos:** `accent` es el acento de la paleta y `kudos`, el amarillo de la moneda, que se usa de fondo (con `on-kudos`), de borde o en un icono, nunca como color de un texto.
- **`line` es para separadores y tarjetas.** El borde de un campo es `line-strong` (≥ 3:1), siempre con `border`.
- **Opacidad:** `bg-surface/60` en clases y `color-mix(in srgb, var(--color-x) 35%, transparent)` en CSS.
- **Lo nuevo va en `@theme`:** tamaños, animaciones y anchos propios se definen ahí con un comentario que diga para qué son. No hay `tailwind.config.js`, *plugins* ni valores arbitrarios repetidos.
- **Clases que no existen:** Tailwind las ignora sin avisar. `pnpm build && pnpm check:classes` busca cada clase de `src/` en el CSS compilado.
- **Tipografía:** `font-display` (Fraunces) en titulares y `font-sans` (Inter) en el texto, autoalojadas. Escala propia de `text-display` a `text-caption` (12 px, el mínimo legible).
- **`twMerge` se importa de `lib/twMerge.js`**, no de `tailwind-merge`: el de serie toma `text-small` por un color y borra el color de texto que va antes. No hay `cn()`.
- **Foco común** en todo control: `focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2`. El color sale de los tokens.
- **Primitivas.** `Button` tiene una sola API (`primary|secondary|ghost|danger|link` × `md|lg`); un enlace con aspecto de botón es `<Button as={Link} to=…>`, sin clases escritas a mano. Los campos son `Input`, `Textarea`, `Select`, `Checkbox` y `Radio`, también en filtros y en la administración. `PageHeader` (el único `h1` de la página) y `SectionHead` son las únicas cabeceras; dentro de una página con su `h1`, `FeedbackState` lleva `titleAs="h2"`. Unos datos que no han llegado se avisan con `LoadError`, y la foto de una persona es `Avatar`.
- **Banda del ranking** (`.home-ranking`): reasigna los tokens para que las piezas de siempre se lean sobre ella. Los tokens derivados se resuelven en `<html>`, así que hay que reasignarlos a mano.
- **Trampas de Tailwind 4:** `-rotate-3` y `scale-*` son las propiedades `rotate` y `scale`, no `transform` (una animación que use `transform` se suma a ellas), y el reset de márgenes alcanza a todos los elementos, también al `<dialog>`. Lo que Tailwind 3 hacía por defecto y se quiso conservar está en `@layer base`.

**Modo oscuro y temas.** `useTheme` guarda `{palette, mode}` en `localStorage['kudos.theme']` y lo aplica en `<html>` (`data-palette` y la clase `dark`). Un `<script>` en línea de `index.html` hace lo mismo antes del primer pintado para que no parpadee: **si cambia uno, cambia el otro.** La cascada va en el orden `:root`, `.dark`, `[data-palette]` y `.dark[data-palette]`. El cambio se anima con una transición de vista y es instantáneo si el navegador no la admite o se pide menos movimiento.

**Anchos de página:** los elige `App.jsx` según la ruta (panel, lectura o contenido); una página no pone el suyo.

## 4. Decisiones de UI

Lo que no se deduce del código o sería fácil deshacer sin querer.

**Contenido y datos**

| Decisión | Detalle |
|---|---|
| Sin secciones vacías | Sin datos, no hay bloque |
| *Placeholder* generativo | Un ítem sin imagen pinta un degradado a partir de su nombre, el icono de la categoría y sus iniciales |
| Atributos | Genéricos a partir de `attribute_schema`: ninguna categoría tiene código propio. Los `show_in_card` van en la tarjeta y como chips en la ficha; el resto, en `ItemFacts` |
| Atribución | Obligatoria ([../legal/cumplimiento.md](../legal/cumplimiento.md)): la fuente de los datos y de la descripción al pie de la ficha, el autor y la licencia bajo el póster si es de Commons, y TMDB e IGDB en el pie de todas las páginas. En tarjetas y listados no se pinta |
| Notas | Enteros sobre 100 ([ADR 0008](../adr/0008-escala-0-100.md)), también las medias, que la API da con un decimal. Se vota siempre con el dial y con confirmación. Los textos accesibles dicen «de 100» |
| Enlace al perfil de un usuario | Siempre con `UserLink`: enlaza si la API manda `username` y, si no (perfil privado), deja el nombre como texto |
| Bloquear a una persona | Desde el «⋯» de su perfil, de sus comentarios y de su tarjeta en «Almas gemelas» y en «Conexiones» (ahí su perfil puede ser privado). El perfil de alguien bloqueado da un 404; que el bloqueo es propio se sabe por la lista de quien mira (`useBlockedUsers`), y entonces se ofrece deshacerlo. Uno recibido se ve como un perfil que no existe |
| Seguir a una persona | Solo desde su perfil público; las sugerencias de `/siguiendo` llevan a él, para ver a quién se sigue antes de hacerlo. El botón cambia de texto («Seguir» / «Dejar de seguir») y no lleva además `aria-pressed`, que lo diría dos veces. La lista de seguidores está en el propio perfil público y solo la ve su dueño |
| Actividad (`/siguiendo`) | Las valoraciones seguidas de la misma persona se agrupan en el navegador, con todas las páginas cargadas juntas (`groupActivity`): si lo hiciera la API, un grupo se partiría entre dos páginas. Solo se juntan las del mismo día, porque el grupo lleva una sola fecha |
| `item.creator` puede ser `null` | Los ítems importados no tienen creador |
| Aplazado | «Cara a cara» y «Trivia» ([../producto/vision.md](../producto/vision.md) §3) |

**Votar, ficha y *wishlist***

| Decisión | Detalle |
|---|---|
| Votar en dos pasos | «¿Lo conoces?» y después la nota o el interés ([ADR 0005](../adr/0005-votacion-dos-pasos-wishlist.md)). La pregunta va en su caja, nunca encima de la imagen, y todo se puede hacer con el teclado |
| «No me interesa» solo se marca en «Descubrir» | A la ficha llega quien ya ha elegido ver ese ítem. Si ya está descartado, la ficha lo dice y deja deshacerlo, sin decir dónde se marcó: quitar algo de la *wishlist* también lo guarda así |
| El dial de votación (`RatingDial`) | Fuera de «Descubrir» y del onboarding se abre en `RateModal`. La nota no se envía hasta pulsar «Confirmar 84»: un dedo que resbala no vota. El 0 es una nota y sin nota se pinta «–», así que se compara con `null`. El teclado y los lectores de pantalla usan un `<input type="range">` invisible, que trae las teclas y los gestos del móvil; el puntero, el anillo, con 46 px de zona táctil. `touch-action: none` va solo en el dibujo, para que arrastrar no desplace la página. El ángulo, el tope entre el 100 y el 0 y las cifras escritas se calculan en `features/votes/ratingDial.js`. No se anima |
| Colores del dial | `rating-low`, `rating-mid` y `rating-high`, iguales en las cuatro paletas. Contrastan 3:1 con `surface` y con `line`; por eso el amarillo es ocre en claro. El color nunca va solo: el centro dice la nota y su palabra |
| «La quiero» dice el estado, no la acción | Lleva `aria-pressed`; un texto como «Quitar» lo contradiría. Con nota va desactivado, porque la API no convierte una nota en `want` |
| Los botones no se desactivan mientras se vota | Perderían el foco: se ignoran los clics repetidos |
| Quitar de la *wishlist* no pide confirmación | Se deshace desde el *toast*, que no caduca si se quitó con el teclado o un lector de pantalla |
| «Elige por mí» lo resuelve la API | Elige entre toda la *wishlist*, no entre las páginas cargadas |
| Onboarding | Sale tras el login si `interests` está vacío; saltarlo lo apaga hasta el siguiente login. Si se llega desde un enlace de comparación, empieza por los títulos de quien invita y termina en la comparación, no en la portada. Con 5 o más valoraciones importadas, termina en los intereses: la votación rápida ya no hace falta |
| Importar notas (`/importar`) | La fase sale de la última importación del servidor: no se guarda nada en el navegador y se puede salir y volver. El final se detecta en cualquier página (`useImportCompletion`, en `App`) y entonces se vuelven a pedir los votos y lo que depende de ellos; quien no importa no hace peticiones de más. El resultado solo se enseña si se la ha visto en curso en esa visita; si no, el formulario, con una línea sobre la anterior. Un solo botón importa las encontradas; las dudosas son opcionales. La plantilla solo lleva la cabecera: una fila de ejemplo se importaría por descuido. Un servicio nuevo es una entrada más de `IMPORT_SERVICES` (`features/imports/imports.js`), sin logo y con tres pasos como mucho. TMDB no lleva archivo (`canConnect`): se da permiso allí y se vuelve por `/importar/tmdb`, que termina la conexión y pasa a `/importar` |
| «Compara tus gustos» | El aviso de qué se enseña va siempre a la vista, no solo al crear el enlace: es el consentimiento. No hay «Crear otro»: se anula, con confirmación, y se crea. `/comparar/:code` lleva `noindex` y sus meta no se cachean en el CDN, para que al anular el enlace deje de salir el nombre (su imagen, un minuto) |
| «Almas gemelas» (`/almas-gemelas`) | El aviso aprobado va siempre a la vista antes del botón de activar: es el consentimiento. La fecha de nacimiento se pide ahí aunque ya esté en el perfil, para que un error de la API tenga su campo. La lista se pide en cada visita (`staleTime: 0`), y al bloquear a alguien se vacía. «No me interesa» pide confirmación porque no se puede deshacer, y desactivar, porque rompe las conexiones. Por lo mismo la pide el perfil si la fecha de nacimiento se borra o cambia de grupo de edad |
| Conectar | Mientras no sea mutuo, solo lo sabe quien ha pulsado, y el texto no da a entender que la otra persona lo haya visto o rechazado. En una comparación, a quien no tiene activado «Almas gemelas» se le ofrece activarlo ahí mismo, con su aviso; después pulsa «Conectar» otra vez, porque activarlo y conectar son dos decisiones |
| «Qué vemos juntos» (`/conexiones/:partnerId/que-vemos-juntos`) | Si falta el ajuste de alguna de las dos personas, el texto es siempre el mismo; el botón de activar, con el aviso aprobado, solo sale si falta el propio. Los títulos se piden en cada visita y al volver a la pestaña, porque la otra persona puede cerrarlo en cualquier momento. «Elige por los dos» se resuelve en el navegador, al contrario que «Elige por mí»: elige entre los títulos que se ven, que ya están todos cargados |
| «Qué opinan los tuyos», en la ficha | Se pide aparte y llega tarde, así que va fuera del flujo, bajo el sello, en el hueco que deja al lado el reparto de votos: no mueve nada y sin datos no queda un hueco. Ahí no caben más de dos líneas; por eso las notas de las conexiones van en un desplegable. No se guardan al salir de la ficha, porque la otra persona puede ocultarlas en cualquier momento |
| Chat (`/mensajes`) | Consultas periódicas y no WebSockets: los mensajes cada 5 s con la conversación a la vista y los no leídos cada 60 s; con la pestaña oculta, ninguna. Un mensaje enviado no se añade a la caché: lo trae el sondeo, porque adelantarlo saltaría los de la otra persona que hubieran llegado antes. Hasta entonces se pinta desde `useChatStore`, donde uno fallido espera a que se reintente con el mismo `client_id` (la API no lo guarda dos veces). Lo que se escribe es texto: ni HTML ni enlaces. El único enlace es el de un título recomendado, que lo monta la web con su ficha |
| «Recomiéndaselo» | El botón depende de `can_recommend`, que llega con la ficha: pedirlo aparte lo haría aparecer tarde y movería la barra. Con cuatro acciones, la barra ocupa las mismas filas que el esqueleto, salvo con la nota puesta entre 1024 y unos 1050 px: ahí «Recomiéndaselo» baja a una segunda fila. Se envía persona a persona sin cerrar el modal, para mandarlo a varias con la misma frase. Un voto cambia a la vez en la ficha y en los mensajes guardados (`useItemVote`): el sondeo solo trae mensajes nuevos y no lo corregiría |
| Conversación cerrada | Con un 404 se quitan los mensajes y se dice que ya no está disponible, sin el motivo: contaría a quién le han bloqueado. Lo que se estaba escribiendo queda a la vista para copiarlo |
| Conversación con una cuenta borrada | La ruta lleva el id de la conversación y no el de la persona, y es de solo lectura (`partner.id` a `null`). Si pasa con la conversación abierta, tras el 404 se pide por su propio id y, si existe, la URL cambia a él. Entonces se vacía la caché de lo que no está en pantalla y se recargan los avisos: podían llevar el nombre y el avatar de quien se ha ido. Si esa segunda petición falla, solo otro 404 la da por cerrada: con cualquier otro error se puede reintentar |
| Frases para empezar | Salen solo de coincidencias, que es lo que el aviso de «Almas gemelas» dice que se enseña; un desacuerdo contaría un voto que no cubre. Al pulsar una se copia en el campo, no se envía |
| «Mi ADN» | Los datos van siempre en texto y las barras son decorativas (`aria-hidden`). `CulturalDnaCard` es la misma en el perfil propio y en el público. Si faltan títulos, solo lo sabe su dueño |
| La ficha arranca con el ítem de la tarjeta | `placeholderData`: el póster sale en el primer render y la transición no espera a la API |

**Imágenes**

| Decisión | Detalle |
|---|---|
| Prioridad | `lazy` salvo la primera fila de cada página (`eager`), con `fetchpriority="high"` en su primera tarjeta, el LCP habitual, y en el póster de la ficha (`getCardImagePriority`) |
| `srcset` solo en el póster grande | Las tarjetas piden siempre `thumb`: con dos variantes, un móvil de alta densidad elegía `banner` y la portada pasaba de 569 kB a 2.223 kB de imágenes (a 1.818 kB con una variante de 800 px) |
| Precarga con intención | La ficha y su póster se piden tras 100 ms de ratón, foco o dedo apoyado; no al desplazarse |

**Navegación, foco y desplegables**

| Decisión | Detalle |
|---|---|
| Tarjetas y filas como enlaces reales | Un solo enlace por tarjeta, con el título como nombre accesible. Los botones van fuera de él |
| Transición del póster | Solo la tarjeta pulsada lleva `view-transition-name: poster`: dos elementos con el mismo nombre anulan la transición, y un ítem puede salir dos veces en la página |
| Navegación principal | Barra inferior en el móvil, sin menú hamburguesa; desde `md`, en la cabecera. «Mi Kudos» tiene los mismos enlaces en las dos (`useMyKudosItems`) y ahí van las páginas personales; solo «Almas gemelas» se repite en la cabecera, con sesión y desde `lg`, porque con menos ancho dejaría sin sitio al buscador. Lo que se fije abajo respeta `--mobile-nav-space` |
| Cambio de página | El scroll lo lleva `<ScrollRestoration>` y el foco pasa a `main` (`useRouteFocus`), salvo que la página ya lo tenga |
| Retorno tras el login | Se vuelve a la URL de origen completa, nunca a una de autenticación (`lib/authRedirect.js`) |
| Desplegables | `popover="auto"` con `usePopover`, colocados desde script porque *anchor positioning* no es Baseline (§6). El «⋯» de un elemento es siempre `OptionsMenu`. Se cierran al salir el foco con Tab, sin atraparlo |
| Menú o navegación | `role="menu"` y flechas solo en los menús de acciones (la píldora de usuario y el «⋯»). La hoja de «Mi Kudos» es navegación y la campana, un panel: sin `role` de menú |
| Diálogos | `Modal` es un `<dialog>` con `showModal()`. Quien lo usa lo deja montado y cambia `isOpen`: desmontarlo quita la animación de salida. Con `isBusy` no se cierra. Los *toasts* quedan detrás de él, así que el error del servidor va dentro, en `error`. Para una acción de la API se usa `ConfirmModal`, también si pide datos (con `describeContent={false}`): el estado que lo abre es a la vez lo que recibe la mutación. El botón de confirmar dice el verbo concreto, nunca «Confirmar» a secas; el del dial lleva la nota («Confirmar 84») |
| Buscador | Patrón *combobox* de ARIA. Enter no abre resultados antiguos |
| Notificaciones | Sondeo cada 60 s con la pestaña visible; sin websockets |

**Formularios**

| Decisión | Detalle |
|---|---|
| `noValidate` con Zod | Los mensajes son solo los de Zod. Excepción: un formulario con un campo de fecha, porque una fecha a medio borrar llega vacía y solo la validación nativa la detecta |
| Errores anunciados | `FormErrorAnnouncer` lee los que aparecen sin que el foco vaya a su campo (el 422 de la API) |
| Al enviar | Se bloquea el botón, no los campos. Cada campo de cuenta lleva su `autocomplete` y su `enterKeyHint` |
| Ayuda de un campo | `hint` de `Input`: el error ocupa su sitio, para que el formulario no salte ni diga dos veces lo mismo |
| Inicio de sesión | El campo se llama «Nombre de usuario», pero es `type="text"` sin validar el formato: quien tiene correo en el perfil puede entrar con él |

**Movimiento**

| Decisión | Detalle |
|---|---|
| Movimiento reducido, por componente | No hay una regla global. Lo decorativo se anima con `motion-safe:`; lo que orienta añade `motion-reduce:animate-fade-short`, un fundido sin desplazamiento; los indicadores de carga giran más despacio, porque quietos no dirían que algo está en curso. Lo que se mueve desde JS (`scrollTo`, transiciones de vista) mira la preferencia a mano |
| CSS antes que `motion` | `motion` queda para arrastrar (`SwipeVoteCard`, `Reorder`) y para la recompensa diaria, siempre en piezas perezosas y dentro de `MotionScope`, para que no entre en la carga inicial |

## 5. Convenciones

- La lógica va en hooks; los componentes solo pintan. Las llamadas a la API, solo en los hooks de consultas y mutaciones, con `axiosClient`.
- **Claves de React Query:** arrays con el dominio primero (`['items', 'search', q]`), en una constante `X_KEYS`. Lo que cambia con la sesión lleva `userId | 'guest'` en la clave. Cada mutación invalida con precisión lo que cambia; votar, `VOTE_INVALIDATE_KEYS`. Al quedarse sin usuario, sea cual sea la causa, `queryClient` se vacía entero; un *store* con datos personales tiene que vaciarse también y no guardarse en el navegador.
- **Errores de la API:** `axiosClient` rechaza con un `ApiError` (`status`, `code`, `details`; `status` 0 sin respuesta). Las mutaciones usan `useBaseMutation`, que con `setError` marca en el formulario los campos de un 422 y adelanta `isPending` para que un doble clic no envíe dos veces. Un 404 se distingue con `error.status`. `queryClient` reintenta una vez las consultas, salvo un 403 o un 404, que no van a cambiar.
- **Textos** en español, tuteando y cortos; mayúscula solo en la inicial («Guardar cambios»); «kudos» es la moneda y «Kudos», la marca.
- **Accesibilidad:** `aria-label` en los botones que solo tienen icono, y con el nombre del elemento si se repiten («Eliminar «X»»); los campos, con etiqueta; todo se usa con el teclado; si desaparece lo que tenía el foco, el foco pasa a un sitio con sentido; contraste AA. ESLint (`jsx-a11y`) y `scripts/visual-check.sh` cubren una parte.
- ***Mobile-first*:** prueba a 360 px.
- **Verificación:** `pnpm lint`, `pnpm test`, `pnpm build`, los E2E ([e2e.md](e2e.md)) y `scripts/visual-check.sh` para lo visual ([uso](../../Frontend/README.md#-scripts)).

## 6. Navegadores

**Objetivo: Baseline *Widely available***, lo que lleva al menos 30 meses en las versiones estables de Chrome, Edge, Firefox y Safari. Es un criterio estándar y comprobable, y el público de Kudos (14+, web) usa versiones recientes.

- **Widely available:** se usa sin alternativa.
- **Newly available** (*popover*, *invoker commands*, View Transitions, `closedby`, `fetchpriority`…): solo como mejora progresiva; sin ello la función tiene que seguir funcionando.
- **No Baseline** (*anchor positioning*, `focusgroup`…): solo con una alternativa.
- El grupo de cada característica se mira en MDN, en webstatus.dev o con `modern-web-guidance` (desde `Frontend/`, `docker compose run --rm kudos-frontend pnpx modern-web-guidance@latest search "…"`).

**Configuración.** El objetivo de compilación está en dos sitios que deben coincidir: `build.target` de `vite.config.js` y `browserslist` de `package.json`. Los dos son Baseline Widely available a 1 de mayo de 2025, fijado a una fecha para que el *build* no cambie solo al actualizar dependencias (la palabra clave de Vite se mueve con cada versión mayor). Es un suelo de compilación, no la lista de navegadores con soporte. Adelantar la fecha es una decisión aparte.

**Tailwind 4** pide Safari 16.4, Chrome 111 y Firefox 128, y no se puede cambiar. Por debajo, la opacidad de los tokens cae al color de Azulejo en claro.

# Frontend: arquitectura

Decisiones, reglas y trampas de la SPA. No es un inventario: qué hay en cada carpeta, qué props acepta un componente o qué clave usa una consulta se lee en el código, que lleva sus porqués en los comentarios. Las rutas son relativas a `Frontend/src/` salvo que se diga otra cosa.

**Stack:** React 19 + Vite 8 (JSX, sin TypeScript), React Router 7 con router de datos, React Query 5 + axios, Zustand para la sesión, react-hook-form + zod 4, Tailwind 4, Leaflet y `motion` (solo en piezas perezosas). Las versiones, en `package.json`.

- **Node 22 y pnpm fijados** (`engines`: `22.x` y `packageManager`). Vercel lee `engines`: con una cota abierta compilaría y ejecutaría `api/` con la siguiente versión mayor de Node en cuanto saliera. Los E2E en local usan el Node de la imagen de Playwright ([e2e.md](e2e.md) §2).
- **`zod/mini`:** funciones sueltas (`z.string().check(z.minLength(…))`) para que el bundler deje fuera lo que no se usa. No trae mensajes por defecto: cada regla lleva el suyo.

**Despliegue:** Vercel, en `kudos.dcerdan.es`.

Qué reciben los rastreadores y cómo se dibuja la imagen para compartir: [seo.md](seo.md).

**Vistas previas:** Vercel construye las de las ramas que cambian `Frontend/` en algún commit desde que salieron de `main`; el resto salen como «Canceled by Ignored Build Step». Lo decide `scripts/vercel-ignore-build.sh` (el `ignoreCommand` de `vercel.json`), que explica sus casos. Ante la duda construye, y en producción siempre: `main` no se publica con cada push, sino con el *deploy hook* ([infra/operacion.md](../infra/operacion.md) §2).

## 1. Estructura

Qué va en cada carpeta está en [../arquitectura.md](../arquitectura.md#frontend).

**Dónde va un archivo nuevo:**

1. Si es de una función, en su carpeta, sea página, hook o componente. Si lo usan varias, en la que es su dueña; las demás lo importan de ahí.
2. A `components/ui/`, `hooks/` o `lib/` solo va lo que no sabe nada del dominio.
3. Las carpetas de `features/` son planas, sin `components/`, `hooks/` ni `pages/` dentro: el nombre ya lo dice (`XPage.jsx` es una página; `useXPage.js`, su lógica, que devuelve `{ state, actions }`; `useXQueries.js` y `useXMutations.js`, sus llamadas a la API). Una página que solo llama a su consulta o no tiene estado no necesita `useXPage`.
4. Se importa el archivo concreto, sin `index.js` que reexporte: metería páginas perezosas en el chunk inicial.

Las funciones puras llevan sus tests en `tests/lib/`, estén en `lib/` o en una función.

- **Sesión.** La credencial es la cookie `httpOnly` de la API ([ADR 0007](../adr/0007-cookie-sanctum.md)); `localStorage['kudos_session']` solo guarda el `user`. `selectIsAuthenticated` mira si hay `user`, y un 401 lo limpia. `useSessionSync` lo refresca al arrancar. Cerrar sesión lo limpia solo si la API la ha cerrado: si falla, se avisa y el usuario sigue dentro.
- **Elementos globales.** `AddToListModal`, la recompensa diaria y el botón de subir se montan una vez, en `App.jsx`.
- **Leaflet** solo se importa en `PlaceMap.jsx`, que se carga con `React.lazy`.

## 2. Rutas

La lista está en `routes/routes.jsx`. Reglas:

- **Acceso:** público, invitado, con sesión o admin, según el guarda. `/verify-email` y `/password-reset/:token`, ya retiradas, llevan al inicio de sesión: hay enlaces antiguos.
- **El estado que se pueda compartir o recuperar va en la URL:** la pestaña de `/profile/:tab?`, la búsqueda, el orden y los filtros de Explorar («En mis plataformas» va sin decir cuáles: son privadas; un valor que la API rechazaría se ignora) y la categoría de la *wishlist* y de «Mi ADN». Cambiar un filtro usa `replace` (atrás vuelve a la página anterior); cambiar de pestaña, `push`.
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
- **Primitivas.** `Button` tiene una sola API (`primary|secondary|ghost|danger|link` × `md|lg`); un enlace con aspecto de botón es `<Button as={Link} to=…>`, sin clases escritas a mano. Los campos son `Input`, `Textarea`, `Select`, `Checkbox` y `Radio`, también en filtros y en la administración; `Switch` es para lo que se guarda al cambiarlo, sin botón. `PageHeader` (el único `h1` de la página) y `SectionHead` son las únicas cabeceras; dentro de una página con su `h1`, `FeedbackState` lleva `titleAs="h2"`. Unos datos que no han llegado se avisan con `LoadError`, y la foto de una persona es `Avatar`.
- **Banda del ranking** (`.home-ranking`): reasigna los tokens para que las piezas de siempre se lean sobre ella. Los tokens derivados se resuelven en `<html>`, así que hay que reasignarlos a mano. En `taquilla` lleva una máscara que recorta lo que se salga: lo que se fije o flote va fuera de ella.
- **Trampas de Tailwind 4:** `-rotate-3` y `scale-*` son las propiedades `rotate` y `scale`, no `transform` (una animación que use `transform` se suma a ellas), y el reset de márgenes alcanza a todos los elementos, también al `<dialog>`. Lo que Tailwind 3 hacía por defecto y se quiso conservar está en `@layer base`.

**Modo oscuro y temas.** `useTheme` guarda `{palette, mode}` en `localStorage['kudos.theme']` y lo aplica en `<html>` (`data-palette` y la clase `dark`). Un `<script>` en línea de `index.html` hace lo mismo antes del primer pintado para que no parpadee: **si cambia uno, cambia el otro.** La cascada va en el orden `:root`, `.dark`, `[data-palette]` y `.dark[data-palette]`. El cambio se anima con una transición de vista y es instantáneo si el navegador no la admite o se pide menos movimiento.

**Anchos de página:** los elige `App.jsx` según la ruta (panel, lectura o contenido); una página no pone el suyo.

## 4. Decisiones de UI

Lo que no se deduce del código o sería fácil deshacer sin querer.

### Contenido y datos

- **Sin secciones vacías.** Sin datos, no hay bloque.
- ***Placeholder* generativo.** Un ítem sin imagen pinta un degradado a partir de su nombre, el icono de la categoría y sus iniciales.
- **Atributos.** Genéricos a partir de `attribute_schema`: ninguna categoría tiene código propio. Los `show_in_card` van en la tarjeta y como chips en la ficha; el resto, en `ItemFacts`. Los `filterable` son los filtros de Explorar; qué órdenes y rangos hay y cómo van en la URL son las listas de `exploreFilters.js`, sin condiciones por categoría en los componentes.
- **Atribución.** Obligatoria ([../legal/cumplimiento.md](../legal/cumplimiento.md)): la fuente de los datos y de la descripción o la biografía al pie de la ficha y de la página de cada persona, el autor y la licencia bajo el póster si es de Commons, y TMDB e IGDB en el pie de todas las páginas. En tarjetas y listados no se pinta.
- **Notas.** Enteros sobre 100 ([ADR 0008](../adr/0008-escala-0-100.md)), también las medias, que la API da con un decimal. Se vota siempre con el dial y con confirmación. Los textos accesibles dicen «de 100».
- **Podio.** Los tres primeros van en el DOM en su orden y solo la columna de la rejilla pone al primero en el centro: el lector de pantalla y el teclado siguen el 1, 2 y 3. El puesto se dice con su número, nunca solo con el color de la medalla. Es el mismo `Podium` para personas y para ítems (`shape`), y sus medidas están en `podium.js`, de donde las toma también su hueco de carga: así miden lo mismo.
- **Curiosidades de un ranking** (`RankingColumns`). Acompañan al ranking, no compiten con él: al lado de la lista en el escritorio y detrás de la paginación en el móvil. No son tarjetas iguales: una va en grande y las demás, a distintos anchos y separadas solo por filetes. La API puede no mandar cualquiera de ellas y nada en la pantalla lo señala; las claves que `curiosities.js` no conoce no se pintan. Los títulos no llevan género y hacen gracia sin reírse de nadie.
- **Enlace al perfil de un usuario.** Siempre con `UserLink` (en el podio, el enlace ocupa todo el peldaño): enlaza si la API manda `username` y, si no (perfil privado), deja el nombre como texto.
- **Bloquear a una persona.** Desde el «⋯» de su perfil, de sus comentarios y de su tarjeta en «Almas gemelas» y en «Conexiones» (ahí su perfil puede ser privado). El perfil de alguien bloqueado da un 404; que el bloqueo es propio se sabe por la lista de quien mira (`useBlockedUsers`), y entonces se ofrece deshacerlo. Uno recibido se ve como un perfil que no existe.
- **Seguir a una persona.** Solo desde su perfil público; las sugerencias de `/siguiendo` llevan a él, para ver a quién se sigue antes de hacerlo. El botón cambia de texto («Seguir» / «Dejar de seguir») y no lleva además `aria-pressed`, que lo diría dos veces. La lista de seguidores está en el propio perfil público y solo la ve su dueño.
- **Actividad (`/siguiendo`).** Las valoraciones seguidas de la misma persona se agrupan en el navegador, con todas las páginas cargadas juntas (`groupActivity`): si lo hiciera la API, un grupo se partiría entre dos páginas. Solo se juntan las del mismo día, porque el grupo lleva una sola fecha.
- **«Lo tuyo», en la portada.** Cada parte usa la petición de su página y ninguna espera a otra. El hueco es de una línea: un texto nuevo tiene que caber a 320 px (unos 38 caracteres). Los mensajes sin leer van en la línea del título, que ya tiene su sitio, porque llegan tarde y solo si los hay. Una parte que falla se queda como enlace, con lo que hay en su página. De otras personas solo se dice cuántas son.
- **Kudos.** Los motivos, las cantidades y las recompensas salen siempre de la API. Una acción que puede darlos usa `useKudosMutation`: sube el total de la cabecera y los cuenta en el mismo toast del éxito, nunca en otro. Los que llegan sin hacer nada en ese momento (un «me gusta», una propuesta aceptada, la importación) no avisan: se ven en `/tus-kudos`.
- **Niveles e insignias.** El nivel va siempre con su nombre, y una insignia sin conseguir se distingue por el borde discontinuo y su progreso, no solo por el gris. La celebración sale de los avisos de la campana (`useAchievementToast`) y no de la respuesta de cada acción, que no los trae: así vale también para los que llegan por lo que hace otra persona. Es un solo toast, aparte del de los kudos, y espera a que se cierre la recompensa diaria, que lo taparía. Los avisos que ya había al entrar no se celebran.
- **`item.creator` puede ser `null`.** Los ítems importados no tienen creador.
- **Aplazado.** «Cara a cara» y «Trivia» ([../producto/vision.md](../producto/vision.md) §3).

### Votar, ficha y *wishlist*

- **Votar en dos pasos.** «¿Lo conoces?» y después la nota o el interés ([ADR 0005](../adr/0005-votacion-dos-pasos-wishlist.md)). La pregunta va en su caja, nunca encima de la imagen, y todo se puede hacer con el teclado.
- **«No me interesa» solo se marca en «Descubrir».** A la ficha llega quien ya ha elegido ver ese ítem. Si ya está descartado, la ficha lo dice y deja deshacerlo, sin decir dónde se marcó: quitar algo de la *wishlist* también lo guarda así.
- **El dial de votación (`RatingDial`).** Fuera de «Descubrir» y del onboarding se abre en `RateModal`. La nota no se envía hasta pulsar «Confirmar 84»: un dedo que resbala no vota. El 0 es una nota y sin nota se pinta «–», así que se compara con `null`. El teclado y los lectores de pantalla usan un `<input type="range">` invisible, que trae las teclas y los gestos del móvil; el puntero, el anillo, con 46 px de zona táctil. `touch-action: none` va solo en el dibujo, para que arrastrar no desplace la página. El ángulo, el tope entre el 100 y el 0 y las cifras escritas se calculan en `features/votes/ratingDial.js`. No se anima.
- **Colores del dial.** `rating-low`, `rating-mid` y `rating-high`, iguales en las cuatro paletas. Contrastan 3:1 con `surface` y con `line`; por eso el amarillo es ocre en claro. El color nunca va solo: el centro dice la nota y su palabra.
- **«La quiero» dice el estado, no la acción.** Lleva `aria-pressed`; un texto como «Quitar» lo contradiría. Con nota va desactivado, porque la API no convierte una nota en `want`.
- **Los botones no se desactivan mientras se vota.** Perderían el foco: se ignoran los clics repetidos.
- **Quitar de la *wishlist* no pide confirmación.** Se deshace desde el *toast*, que no caduca si se quitó con el teclado o un lector de pantalla.
- **«Elige por mí» lo resuelve la API.** Elige entre toda la *wishlist*, no entre las páginas cargadas.
- **Código de recuperación del registro.** La sesión ya está abierta, pero hasta marcar que se ha guardado, `App` lleva a él desde cualquier página, salvo los textos legales, sin perder la de origen, y la recompensa diaria espera. Si la sesión caduca antes, el código sigue en pantalla y después se pide entrar. Solo está en memoria: al recargar se pierde, y se genera otro en «Ajustes».
- **Onboarding.** Sale tras el login o el registro a quien no tiene `interests` o lo dejó a medias. El paso va en la URL (`?step=`) y por dónde va cada cuenta se guarda en el navegador (`kudos.onboarding`): en otro, quien ya eligió intereses no lo ve. Mientras está a medias, «Lo tuyo» enlaza a él. Todos los pasos se pueden saltar, y llegar al resumen lo da por hecho. En el de las funciones sociales, seguir sin activar nada se guarda como decisión (`social_settings_decided`). La votación rápida se omite con títulos suficientes para el ADN, sean votados o importados. En ella, «Saltar este paso» va junto al progreso y nunca junto al dial, donde se confundía con pasar de título, y el alto de la imagen es fijo para que el dial no se mueva entre títulos. Los interruptores son los de «Ajustes» y ninguno viene marcado ni se recomienda. Desde un enlace de comparación solo se piden los intereses y los títulos de quien invita, aunque el recorrido completo estuviera a medias, salvo que la URL pida otro paso; termina en la comparación, que dice dónde está el resto.
- **«Completa tu Kudos» (portada con sesión).** Cada punto sale de datos que ya tiene la cuenta, no de una marca propia; solo se guardan el cierre y haber decidido sobre las funciones sociales. Si falla la petición de un punto, ese punto no sale: no se sabe si está hecho. Va debajo de «Para ti», porque carga más tarde y más arriba movería lo que se está viendo. Con el onboarding a medias no sale: en su lugar está el enlace «Sigue con los primeros pasos» de «Lo tuyo».
- **«Cómo funciona» (`/como-funciona`).** Explica qué hace cada función, qué pide y qué ven los demás. Sus cifras están escritas a mano y son las de `Backend/config/{kudos,dna,affinity}.php`: quien cambie una allí la cambia también en `HowItWorksPage`, y `tests/lib/guide.test.js` falla si no coinciden.
- **Importar notas (`/importar`).** La fase sale de la última importación del servidor: no se guarda nada en el navegador y se puede salir y volver. El final se detecta en cualquier página (`useImportCompletion`, en `App`) y entonces se vuelven a pedir los votos y lo que depende de ellos; quien no importa no hace peticiones de más. El resultado solo se enseña si se la ha visto en curso en esa visita; si no, el formulario, con una línea sobre la anterior. Un solo botón importa las encontradas; las dudosas son opcionales. La plantilla solo lleva la cabecera: una fila de ejemplo se importaría por descuido. Solo tienen opción propia los servicios que exportan las notas o dejan conectar la cuenta; las demás webs entran por «Archivo CSV», con la plantilla. Un servicio nuevo es una entrada más de `IMPORT_SERVICES` (`features/imports/imports.js`), sin logo y con tres pasos como mucho. TMDB no lleva archivo (`canConnect`): se da permiso allí y se vuelve por `/importar/tmdb`, que termina la conexión y pasa a `/importar`. Con el onboarding a medias, sus salidas devuelven a él.
- **«Compara tus gustos».** El aviso de qué se enseña va siempre a la vista, no solo al crear el enlace: es el consentimiento. No hay «Crear otro»: se anula, con confirmación, y se crea. `/comparar/:code` lleva `noindex` y sus meta no se cachean en el CDN, para que al anular el enlace deje de salir el nombre (su imagen, un minuto).
- **«Ajustes» (`/profile/settings`).** Reúne todo lo que se comparte, los avisos en el dispositivo y lo que se puede hacer con los datos; la edición del perfil solo lleva los datos de la persona. Algo nuevo que se comparta es una entrada de `SHARING_SETTINGS` (`features/profile/sharingSettings.js`), con lo que verán los demás, y se pinta con `SharingSwitches`, también fuera de «Ajustes»: así su aviso es el mismo en todas partes. «Almas gemelas» no es un interruptor, porque activarla pide la fecha de nacimiento y desactivarla, confirmación. A una sección se enlaza con `getSettingsPath`.
- **«Almas gemelas» (`/almas-gemelas`).** Se activa y se desactiva también en «Ajustes». El aviso aprobado va siempre a la vista antes del botón de activar: es el consentimiento. La fecha de nacimiento se pide ahí aunque ya esté en el perfil, para que un error de la API tenga su campo. La lista se pide en cada visita (`staleTime: 0`), y al bloquear a alguien se vacía. «No me interesa» pide confirmación porque no se puede deshacer, y desactivar, porque rompe las conexiones. Por lo mismo la pide el perfil si la fecha de nacimiento se borra o cambia de grupo de edad.
- **Conectar.** Mientras no sea mutuo, solo lo sabe quien ha pulsado, y el texto no da a entender que la otra persona lo haya visto o rechazado. En una comparación, a quien no tiene activado «Almas gemelas» se le ofrece activarlo ahí mismo, con su aviso; después pulsa «Conectar» otra vez, porque activarlo y conectar son dos decisiones.
- **«Qué vemos juntos» (`/conexiones/:partnerId/que-vemos-juntos`).** Si falta el ajuste de alguna de las dos personas, el texto es siempre el mismo; el botón de activar, con el aviso aprobado, solo sale si falta el propio. Los títulos se piden en cada visita y al volver a la pestaña, porque la otra persona puede cerrarlo en cualquier momento. «Elige por los dos» se resuelve en el navegador, al contrario que «Elige por mí»: elige entre los títulos que se ven, que ya están todos cargados.
- **«Qué opinan los tuyos», en la ficha.** Se pide aparte y llega tarde, así que va fuera del flujo, bajo el sello, en el hueco que deja al lado el reparto de votos: no mueve nada y sin datos no queda un hueco. Ahí no caben más de dos líneas; por eso las notas de las conexiones van en un desplegable. No se guardan al salir de la ficha, porque la otra persona puede ocultarlas en cualquier momento.
- **Chat (`/mensajes`).** Consultas periódicas y no WebSockets: los mensajes cada 5 s con la conversación a la vista y los no leídos cada 60 s; con la pestaña oculta, ninguna. Un mensaje enviado no se añade a la caché: lo trae el sondeo, porque adelantarlo saltaría los de la otra persona que hubieran llegado antes. Hasta entonces se pinta desde `useChatStore`, donde uno fallido espera a que se reintente con el mismo `client_id` (la API no lo guarda dos veces). Lo que se escribe es texto: ni HTML ni enlaces. El único enlace es el de un título recomendado, que lo monta la web con su ficha.
- **«Recomiéndaselo».** El botón depende de `can_recommend`, que llega con la ficha: pedirlo aparte lo haría aparecer tarde y movería la barra. Con cuatro acciones, la barra ocupa las mismas filas que el esqueleto, salvo con la nota puesta entre 1024 y unos 1050 px: ahí «Recomiéndaselo» baja a una segunda fila. Se envía persona a persona sin cerrar el modal, para mandarlo a varias con la misma frase. Un voto cambia a la vez en la ficha y en los mensajes guardados (`useItemVote`): el sondeo solo trae mensajes nuevos y no lo corregiría.
- **Conversación cerrada.** Con un 404 se quitan los mensajes y se dice que ya no está disponible, sin el motivo: contaría a quién le han bloqueado. Lo que se estaba escribiendo queda a la vista para copiarlo.
- **Conversación con una cuenta borrada.** La ruta lleva el id de la conversación y no el de la persona, y es de solo lectura (`partner.id` a `null`). Si pasa con la conversación abierta, tras el 404 se pide por su propio id y, si existe, la URL cambia a él. Entonces se vacía la caché de lo que no está en pantalla y se recargan los avisos: podían llevar el nombre y el avatar de quien se ha ido. Si esa segunda petición falla, solo otro 404 la da por cerrada: con cualquier otro error se puede reintentar.
- **Frases para empezar.** Salen solo de coincidencias, que es lo que el aviso de «Almas gemelas» dice que se enseña; un desacuerdo contaría un voto que no cubre. Al pulsar una se copia en el campo, no se envía.
- **«Mi ADN».** Los datos van siempre en texto y las barras son decorativas (`aria-hidden`). `CulturalDnaCard` es la misma en el perfil propio y en el público; lo que solo ve su dueño (arquetipo, géneros que menos gustan, popularidad, joya oculta y las vistas por categoría) va fuera de ella y lo dice con `OwnerOnlyNote`. Si faltan títulos, solo lo sabe su dueño. Del arquetipo se comparte el nombre y un enlace a la portada, nada más del ADN.
- **«Estadísticas».** Las cifras de títulos valorados salen solo de `ratings`, `by_category` y los demás campos que no cuentan los títulos retirados: mezclarlas con `total_votes`, `average_rating` o `favorite_category`, que sí los cuentan, haría que no cuadrasen. Lo importado va aparte de lo valorado a mano, con la barra hueca y su cifra, para no depender del color.
- **La galería guarda su sitio.** En el móvil va encima del texto y llega con la ficha completa: `has_gallery`, que ya viene con la tarjeta, dice si hay que reservar la fila. Sin ese dato, o el texto saltaría o quedaría un hueco en las fichas sin imágenes. Una imagen que no carga, en la fila o en el visor, se quita de las dos y cambia la cuenta. El visor da la vuelta en los extremos, para no desactivar el botón que tiene el foco. Las fotos de Commons llevan su pie si la imagen trae `title` y los campos de crédito de `images[]`. A pantalla completa se pone el `<figure>`, con los botones y el pie dentro, porque la API no admite un `<dialog>`; donde no existe (Safari en el iPhone), el botón no sale.
- **En los destinos, la galería son los lugares de interés** (`landmarks`), con el mismo visor. El lugar cuya foto no carga no se quita: queda con el respaldo, porque su nombre y sus enlaces valen sin ella. El crédito solo sale en el visor.
- **El climograma va en dos franjas con sus cifras**, la temperatura encima de la lluvia, y no en un solo dibujo con dos ejes: se lee a 320 px y sin distinguir los colores. Las escalas llegan como mínimo a 30 °C y a 100 mm, para que un desierto no parezca lluvioso. Para los lectores de pantalla el dibujo no existe: los datos, con decimales, van en una tabla `sr-only`.
- **El tráiler se carga al pulsar.** Hasta entonces no se pide nada a YouTube ni a Google, tampoco la miniatura ni un `preconnect`: lo dice el §7 de `/privacidad`.
- **Personas (`/persona/:slug`).** La API manda `slug` solo a quien tiene página; sin él, el nombre va como texto. En «Dirección» y «Creación» los nombres salen de los atributos y se enlazan si coinciden con uno de `people` con ese papel.
- **Las relaciones, los similares y la atribución salen a la vez**, cuando sus dos consultas han respondido o fallado. Nada avisa antes de cuántas filas habrá, así que no se puede reservar su sitio: la que llegase tarde empujaría a las otras. Los títulos conciertan con la categoría de la ficha (`features/items/relations.js`): una categoría nueva de género masculino se añade ahí.
- **La ficha arranca con el ítem de la tarjeta.** `placeholderData`: el póster sale en el primer render y la transición no espera a la API.
- **La página de una persona arranca con lo que traía la ficha**, su nombre y su foto, también con `placeholderData`. Lo que ya se ve no se mueve al llegar el resto: por eso el nombre va alineado arriba y no centrado con la foto, porque los datos de debajo ocupan más o menos según la persona.

### Imágenes

- **Prioridad.** `lazy` salvo la primera fila de cada página (`eager`), con `fetchpriority="high"` en su primera tarjeta, el LCP habitual, y en el póster de la ficha (`getCardImagePriority`).
- **`srcset` solo en el póster grande.** Las tarjetas piden siempre `thumb`: con dos variantes, un móvil de alta densidad elegía `banner` y la portada pasaba de 569 kB a 2.223 kB de imágenes (a 1.818 kB con una variante de 800 px).
- **Precarga con intención.** La ficha y su póster se piden tras 100 ms de ratón, foco o dedo apoyado; no al desplazarse.

### Navegación, foco y desplegables

- **Tarjetas y filas como enlaces reales.** Un solo enlace por tarjeta, con el título como nombre accesible. Los botones van fuera de él.
- **Transición de la imagen pulsada.** El póster de una tarjeta y la foto del reparto viajan hasta la de su página (`useTransitionLink` en el enlace, `useArrivalTransition` en la página). Comparten un solo nombre, `poster`, que solo llevan la imagen pulsada y la que llega, y solo mientras dura la transición: dos elementos con el mismo nombre la anulan, y un ítem o una persona pueden salir dos veces en la página. Desde un enlace sin imagen y al volver atrás, la página se funde.
- **Navegación principal.** Barra inferior en el móvil, sin menú hamburguesa; desde `md`, en la cabecera. «Mi Kudos» reúne las páginas personales en los mismos grupos en las dos (`useMyKudosGroups`); en el móvil añade Ranking, que no está en la barra. Una sección nueva en la cabecera tiene que dejar sitio al buscador a 768 px: por eso ahí se ocultan el nombre del logo y el botón del tema, y los mensajes no tienen icono propio, sino su aviso en «Social». Los resultados tienen un ancho mínimo propio, porque el campo puede ser más estrecho que un título. Lo que se fije abajo respeta `--mobile-nav-space` y suma su alto a `scroll-padding-bottom` y a `--inset-above-nav`, como la posición propia del ranking (`--my-position-space`): así no tapa el foco ni «Volver arriba».
- **«Social».** Las páginas de relación con otras personas comparten pestañas (`SocialLayout`) y conservan su URL; `/gente` solo redirige a la primera. Una página nueva de la sección se añade a `socialTabs` y a su ruta de layout: de ahí salen las pestañas, el grupo de «Mi Kudos» y la sección marcada. En el móvil, una conversación abierta las oculta para dejarle toda la ventana.
- **Cambio de página.** El scroll lo lleva `<ScrollRestoration>` y el foco pasa a `main` (`useRouteFocus`), salvo que la página ya lo tenga.
- **Retorno tras el login.** Se vuelve a la URL de origen completa, nunca a una de autenticación ni al onboarding, que sería el de otra cuenta (`lib/authRedirect.js`).
- **Desplegables.** `popover="auto"` con `usePopover`, colocados desde script porque *anchor positioning* no es Baseline (§6). El «⋯» de un elemento es siempre `OptionsMenu`. Se cierran al salir el foco con Tab, sin atraparlo.
- **Menú o navegación.** `role="menu"` y flechas solo en los menús de acciones (la píldora de usuario y el «⋯»). La hoja de «Mi Kudos» es navegación y la campana, un panel: sin `role` de menú.
- **Diálogos.** `Modal` es un `<dialog>` con `showModal()`. Quien lo usa lo deja montado y cambia `isOpen`: desmontarlo quita la animación de salida. Con `isBusy` no se cierra. Los *toasts* quedan detrás de él, así que el error del servidor va dentro, en `error`. Para una acción de la API se usa `ConfirmModal`, también si pide datos (con `describeContent={false}`): el estado que lo abre es a la vez lo que recibe la mutación. El botón de confirmar dice el verbo concreto, nunca «Confirmar» a secas; el del dial lleva la nota («Confirmar 84»).
- **Buscador.** Patrón *combobox* de ARIA. Enter no abre resultados antiguos.
- **Notificaciones.** Sondeo cada 60 s con la pestaña visible; sin websockets.
- **Aplicación instalable.** El *service worker* (`public/sw.js`) enseña los avisos *push* y, si una navegación falla, la página «Sin conexión»; lo demás no lo toca. No guarda nada, y lo que se le añada tiene que seguir así: ni respuestas de la API ni páginas, que serían de una sesión, ni archivos de la SPA, que dejarían versiones antiguas. Por eso la página va dentro de él, con los colores copiados de Azulejo. Se registra solo en la versión compilada. Cómo se retira: [operacion.md](../infra/operacion.md) §2.
- **«Instalar Kudos».** Solo en «Ajustes», nunca con un aviso que salte solo. Chromium avisa una vez, al cargar, y por eso se captura en `main.jsx` (`useInstallStore`); en el iPhone y el iPad solo se puede explicar. Los iconos de `public/icons/` salen de `logo.svg`: los *maskable* y el de Apple llevan el fondo `canvas` y el logo al 80 % y al 85 %, para que el recorte del sistema no lo toque. Si cambia el logo, se rehacen.
- **Avisos *push*.** El permiso se pide solo al pulsar un botón, porque un «no» en el navegador no se puede volver a preguntar. Se activan por dispositivo en «Ajustes»; los tipos son de la cuenta. «Mensajes» y la wishlist los ofrecen (`PushOffer`) una sola vez entre las dos: activarlos o cerrar la oferta lo guarda el perfil (`push_offer_dismissed`), y así vale en todos los navegadores. La oferta se pinta a la vez que el contenido, para no moverlo.
  - La suscripción del navegador es siempre de la cuenta que tiene la sesión abierta. Cerrar sesión la da de baja en la API en la misma petición, y cualquier final de la sesión (también si caduca) la anula en el navegador (`syncPushWithSession`). Ninguna de las dos cosas retrasa el cierre.
  - Si la sesión caducó y la siguiente en entrar es la misma cuenta, se vuelve a suscribir sola. Qué cuenta era se recuerda solo en memoria: si antes se recarga la página, los avisos se quedan desactivados, y por eso los textos no prometen que vuelvan.
  - Al tocar un aviso, el *service worker* solo abre rutas de Kudos. Si hay una pestaña abierta le manda la ruta y navega la SPA: recargarla perdería los borradores de los mensajes (`useChatStore`).

### Formularios

- **`noValidate` con Zod.** Los mensajes son solo los de Zod. Excepción: un formulario con un campo de fecha, porque una fecha a medio borrar llega vacía y solo la validación nativa la detecta.
- **Errores anunciados.** `FormErrorAnnouncer` lee los que aparecen sin que el foco vaya a su campo (el 422 de la API).
- **Al enviar.** Se bloquea el botón, no los campos. Cada campo de cuenta lleva su `autocomplete` y su `enterKeyHint`.
- **Ayuda de un campo.** `hint` de `Input`: el error ocupa su sitio, para que el formulario no salte ni diga dos veces lo mismo.
- **Inicio de sesión.** El campo se llama «Nombre de usuario», pero es `type="text"` sin validar el formato: quien tiene correo en el perfil puede entrar con él.

### Movimiento

- **Movimiento reducido, por componente.** No hay una regla global. Lo decorativo se anima con `motion-safe:`; lo que orienta añade `motion-reduce:animate-fade-short`, un fundido sin desplazamiento; los indicadores de carga giran más despacio, porque quietos no dirían que algo está en curso. Lo que se mueve desde JS (`scrollTo`, transiciones de vista) mira la preferencia a mano.
- **CSS antes que `motion`.** `motion` queda para arrastrar (`SwipeVoteCard`, `Reorder`) y para la recompensa diaria, siempre en piezas perezosas y dentro de `MotionScope`, para que no entre en la carga inicial.

## 5. Convenciones

- La lógica va en hooks; los componentes solo pintan. Las llamadas a la API, solo en los hooks de consultas y mutaciones, con `axiosClient`.
- **Claves de React Query:** arrays con el dominio primero (`['items', 'search', q]`), en una constante `X_KEYS`. Lo que cambia con la sesión lleva `userId | 'guest'` en la clave. Cada mutación invalida con precisión lo que cambia; votar, `VOTE_INVALIDATE_KEYS`. Invalidar no repite una primera carga en curso: `useBaseMutation` la cancela antes, porque puede traer los datos de antes del cambio. La lista de Explorar con «Sin valorar» va fuera de `['items']` a propósito: votar no la cambia mientras se está en ella. Al quedarse sin usuario, sea cual sea la causa, `queryClient` se vacía entero; un *store* con datos personales tiene que vaciarse también y no guardarse en el navegador.
- **Errores de la API:** `axiosClient` rechaza con un `ApiError` (`status`, `code`, `details`; `status` 0 sin respuesta). Las mutaciones usan `useBaseMutation`, que con `setError` marca en el formulario los campos de un 422 y adelanta `isPending` para que un doble clic no envíe dos veces. Un 404 se distingue con `error.status`. `queryClient` reintenta una vez las consultas, salvo un 403 o un 404, que no van a cambiar.
- **Textos** en español, tuteando y cortos; mayúscula solo en la inicial («Guardar cambios»); «kudos» es la moneda y «Kudos», la marca.
- **Accesibilidad:** `aria-label` en los botones que solo tienen icono, y con el nombre del elemento si se repiten («Eliminar «X»»); los campos, con etiqueta; todo se usa con el teclado; si desaparece lo que tenía el foco, el foco pasa a un sitio con sentido (`recoverFocus` y `focusContent` de `lib/focus.js`, `useRecoverFocusOnChange` y `useRemovableList` de `hooks/`); contraste AA. ESLint (`jsx-a11y`) y `scripts/visual-check.sh` cubren una parte.
- ***Mobile-first*:** prueba a 360 px.
- **Verificación:** `pnpm lint`, `pnpm test`, `pnpm build`, los E2E ([e2e.md](e2e.md)) y `scripts/visual-check.sh` para lo visual ([uso](../../Frontend/README.md#comandos)).

## 6. Navegadores

**Objetivo: Baseline *Widely available***, lo que lleva al menos 30 meses en las versiones estables de Chrome, Edge, Firefox y Safari. Es un criterio estándar y comprobable, y el público de Kudos (14+, web) usa versiones recientes.

- **Widely available:** se usa sin alternativa.
- **Newly available** (*popover*, *invoker commands*, View Transitions, `closedby`, `fetchpriority`…): solo como mejora progresiva; sin ello la función tiene que seguir funcionando.
- **No Baseline** (*anchor positioning*, `focusgroup`…): solo con una alternativa.
- El grupo de cada característica se mira en MDN, en webstatus.dev o con `modern-web-guidance` (desde `Frontend/`, `docker compose run --rm kudos-frontend pnpx modern-web-guidance@latest search "…"`).

**Configuración.** El objetivo de compilación, `build.target` de `vite.config.js`, es Baseline Widely available a 1 de mayo de 2025, fijado a una fecha para que el *build* no cambie solo al actualizar dependencias (la palabra clave de Vite se mueve con cada versión mayor). Es un suelo de compilación, no la lista de navegadores con soporte. Adelantar la fecha es una decisión aparte.

**Tailwind 4** pide Safari 16.4, Chrome 111 y Firefox 128, y no se puede cambiar. Por debajo, la opacidad de los tokens cae al color de Azulejo en claro.

# Auditoría de rendimiento

Diagnóstico medido de la transición tarjeta → ficha, de las consultas de la API en las páginas principales y de las métricas web, hecho el 11 de diciembre de 2026 sobre `main` (`feb9eef`). No cambia código: de aquí salen las issues de la etapa 2 (§7).

- **Todo se ha medido en local** (§2), con una copia de la base de desarrollo ampliada a un volumen realista. Nada contra producción ni contra APIs externas.
- **Relación con las otras auditorías:** [frontend.md](frontend.md) señala desde el código la prioridad de las imágenes (I1-I4), la transición (T1) y el router de datos (§4.4); [backend.md](backend.md) señala los índices (I1-I4). Aquí no se repiten: se citan y se miden.
- **Fuera de alcance:** aplicar los arreglos (etapa 2) y medir producción.

## Índice

1. [Resumen](#1-resumen)
2. [Cómo se ha medido](#2-cómo-se-ha-medido)
3. [Transición tarjeta → ficha](#3-transición-tarjeta--ficha)
4. [Consultas de la API por página](#4-consultas-de-la-api-por-página)
5. [Métricas web](#5-métricas-web)
6. [Lo que ya está bien](#6-lo-que-ya-está-bien)
7. [Issues propuestas para la etapa 2](#7-issues-propuestas-para-la-etapa-2)

Las rutas son relativas a la raíz del repositorio.

**Escala de esfuerzo:** S, menos de medio día; M, uno o dos días; L, más de dos días o con riesgo de regresiones visuales.

## 1. Resumen

- **La transición se captura siempre sin la imagen de la ficha.** En las 24 grabaciones, cuando se toma la captura del estado nuevo, el `<img>` del póster existe pero no ha cargado: la ficha pide la variante `banner`, que la tarjeta nunca ha descargado. En escritorio llega entre 5 y 46 ms después de la captura; con el perfil móvil llega después de que la animación termine (a los 840 ms del clic en películas, a los 1.560 ms en videojuegos). Mientras tanto, la miniatura se desvanece y el póster vuela vacío.
- **La pantalla se congela mientras llegan los datos.** Entre el clic y el inicio de la animación no se pinta ningún fotograma: unos 65 ms en escritorio y unos 285 ms con el perfil móvil. El tope de 800 ms no llega a agotarse con estos perfiles. INP no lo refleja (el clic mide 32-48 ms).
- **Las imágenes que no son 2:3 se desalinean.** La miniatura y la imagen nueva conservan su proporción dentro del grupo, así que en un destino apaisado la nueva ocupa solo la mitad superior. No se estiran.
- **`animate-fade-in` retrasa el contenido de la ficha** unos 120 ms más allá de la transición, aunque no afecta al póster.
- **El listado por categoría no usa su índice.** Filtra con `whereHas('category', slug)` y ordena 11.642 películas en memoria (11,5 ms); filtrando por `category_id` usa el índice que ya existe y baja a 0,3 ms. El recuento de ítems por categoría se repite tres veces en la página de categoría y cuesta entre 5 y 23 ms cada vez.
- **La portada con sesión hace 56 consultas en frío y 34 con la caché llena.** Sin sesión, 25 y 11.
- **CLS alto en cinco páginas.** El pie de página está a la vista mientras se carga y salta al llegar el contenido (en la categoría, el esqueleto del ranking no mide lo mismo que el ranking): CLS de 0,14 a 0,45 en la categoría, la exploración, la ficha y los perfiles.
- **LCP móvil de 3,4 a 4,3 s** en la portada, la ficha, la exploración y el perfil público. Es una cascada (JavaScript → API → imagen), y el JSON de la API viaja sin comprimir: la configuración de nginx del repositorio no activa gzip.

## 2. Cómo se ha medido

**Datos.** La base `kudos_perf`, una copia de la base de desarrollo (125 ítems reales con sus imágenes en `storage/`) ampliada con SQL a un volumen parecido al previsto a largo plazo ([pipeline-catalogo.md](../integraciones/pipeline-catalogo.md) habla de unos 26.000 ítems):

| Tabla | Filas | Cómo |
|---|---|---|
| `items` | 26.000 (12.000 películas, 7.000 series, 5.000 videojuegos, 2.000 destinos; un 3 % inactivos) | Clones de los reales, con sus mismas imágenes y atributos y una popularidad con cola larga |
| `users` y `profiles` | 5.055 (60 % de perfiles públicos) | Sintéticos |
| `votes` | 224.280 (unos 45 por usuario, sesgados hacia los populares; 85 % `vote`, el resto `want` y `not_interested`) | Sintéticos, con `vote_count`, `vote_avg` y `bayes_score` recalculados como `ItemStatsService` |
| `kudos_transactions` | 190.863 | Uno por voto |
| `item_comments` | 20.001 | Sobre los ítems populares |
| `lists` y `list_items` | 1.004 listas (60 % públicas) y 19.903 entradas | Sintéticas |

Como los ítems son clones, los atributos se repiten mucho: eso no cambia el coste de las consultas (recorren las mismas filas), pero sí infla la compresión del JSON (§5.2).

**API.** Una segunda instancia en el contenedor `kudos-app` de Sail, con `php -S` (4 *workers*, opcache activado, `APP_DEBUG=false`, sin caché de configuración ni de rutas), apuntando a `kudos_perf` y a una base de Redis aparte. En producción hay PHP-FPM y nginx, así que los tiempos absolutos cambian; el número de consultas y cuáles son las caras, no.

**Consultas.** Un script de PHP, ejecutado dentro del contenedor, arranca una aplicación nueva por petición, escucha `QueryExecuted` y pasa la petición por el kernel HTTP. Cada endpoint se mide una vez con la caché de Redis vacía ("en frío") y siete con la caché llena ("en caliente"; se da la mediana). El tiempo es el del kernel (middleware, controlador y serialización), sin el arranque del framework ni la conexión a PostgreSQL, que se mide aparte (5-6 ms). Las consultas lentas se han repetido con `EXPLAIN (ANALYZE)` en `psql`.

**Navegador.** Chrome for Testing 159 sin interfaz, controlado con Playwright 1.66 desde la imagen `mcr.microsoft.com/playwright/mcp`, contra el *build* de producción del frontend (`pnpm build` y `pnpm preview`). Dos perfiles:

- **Escritorio:** 1350 × 940, sin limitar la red ni la CPU.
- **Móvil:** 412 × 823 a 2,625 ppp, CPU ×4 y red de 150 ms de RTT a 1,6 Mbit/s de bajada (parecido al perfil móvil de Lighthouse).

Las métricas web salen de `PerformanceObserver` (`largest-contentful-paint`, `layout-shift` y `event`) en cinco cargas en frío de cada página; se da la mediana. La transición se ha grabado con `Page.startScreencast` del protocolo de DevTools (un PNG por fotograma) y con un envoltorio de `document.startViewTransition` que anota cuándo termina la actualización, cuándo empieza y termina la animación, el estado del póster en la captura y los estilos calculados de los pseudoelementos. Es lo que la issue llama "grabación con el navegador sin interfaz".

**Para repetir la medida.** La ampliación de los datos y el recuento de consultas están versionados (`VolumeSeeder` y `Backend/scripts/perf/count-queries.php`): [backend/rendimiento.md](../backend/rendimiento.md). El CLS, el LCP y el alto de los esqueletos se miden con un script que sigue este método, con los mismos perfiles: [frontend/rendimiento.md](../frontend/rendimiento.md).

## 3. Transición tarjeta → ficha

### 3.1 Qué pasa en cada fase

Clic en la primera tarjeta de películas de la portada, de videojuegos en `/videojuegos` y de destinos en `/destinos`; tres repeticiones de cada una por perfil. Tiempos en milisegundos desde el clic.

| Fase | Escritorio | Móvil |
|---|---|---|
| Responde `GET /items/{id}` | 51-59 | 228-259 |
| Termina la actualización (captura del estado nuevo) | 58-75 | 253-277 |
| Empieza la animación (`ready`) | 62-77 | 270-294 |
| Termina la animación (`finished`) | 531-571 | 741-775 |
| Carga la imagen del póster de la ficha | 64-104 | 835-849 (películas), 1.560-1.568 (videojuegos), más de 1.900 (destinos: no llega en la grabación) |
| ¿Imagen cargada en la captura? | No (24 de 24 grabaciones, contando las variantes de §3.2) | |
| Duración del evento `click` (Event Timing) | 40-48 | 32-40 |

En la grabación del perfil móvil no hay ningún fotograma entre los 36 y los 303 ms. A los 370 ms se ve la miniatura a media opacidad en pleno vuelo, y a los 750 ms la animación ha terminado y el póster de la ficha es un rectángulo blanco con su borde. La imagen aparece de golpe a los 840 ms.

### 3.2 Hipótesis

| # | Hipótesis | Veredicto | Evidencia |
|---|---|---|---|
| H1 | La tarjeta usa `thumb` y la ficha `banner`: la captura se toma antes de que cargue la imagen grande, y de ahí el parpadeo | **Confirmada** | La tarjeta pide `thumb` (`Frontend/src/components/items/ItemCard.jsx:18`) y la ficha `banner` (`Frontend/src/components/items/ItemDetailPoster.jsx:8`). En la captura, el `<img>` tiene `complete = false` y `currentSrc` vacío en las 24 grabaciones: el navegador ni siquiera ha empezado a usar la imagen. `::view-transition-new(poster)` es una representación en vivo, así que la imagen aparece cuando carga: en escritorio, en los primeros fotogramas de la animación; en móvil, después de que termine. Mientras, la miniatura se desvanece a lo largo de los 450 ms y el póster queda vacío. Además, `StorageImage` usa `decoding="async"` por defecto (`Frontend/src/components/ui/StorageImage.jsx:5`), y el póster no lo cambia |
| H2 | La ficha pide los datos al llegar y `posterTransition.js` retiene la transición hasta 800 ms | **Confirmada como mecanismo; el tope no se alcanza con estos perfiles** | `waitForNewPoster` (`Frontend/src/hooks/common/posterTransition.js:12-35`) espera dentro de la actualización (`:55-57`) a que aparezca `[data-detail-poster]`, que solo existe cuando llegan los datos (`Frontend/src/pages/ItemDetailPage.jsx:52`). La retención medida es el tiempo de la API: 58-75 ms en escritorio y 253-277 ms en móvil. Durante ese tiempo el navegador no pinta (§3.3, C1). El tope de 800 ms (`posterTransition.js:2`) solo se agotaría si `GET /items/{id}` tardara más; entonces la captura se tomaría con el cargador y no habría póster con el que emparejar la tarjeta |
| H3 | La tarjeta es 2/3 y la ficha tiene la proporción real; sin `object-fit: cover` en `::view-transition-old/new(poster)` la imagen se estira | **Confirmada en parte: no se estira, se desalinea** | Estilos calculados al empezar la animación (grupo de 178,6 × 268 px en escritorio): `object-fit: fill` en los dos pseudoelementos, que se dibujan al ancho del grupo y con su propia proporción. La imagen antigua mide 268 px de alto; la nueva, 267,9 en una película (2:3), 238,2 en un videojuego (3:4) y 134,0 en un destino apaisado. En los fotogramas del destino la imagen nueva ocupa la mitad superior del grupo, superpuesta a la miniatura. Con `height: 100%; object-fit: cover` en los dos pseudoelementos (variante `cover`), la nueva mide 268 px y las dos coinciden. En las películas no hay diferencia |
| H4 | `animate-fade-in` de la página se suma a la transición | **Confirmada para el contenido; no afecta al póster** | La ficha va dentro de `animate-fade-in` (`Frontend/src/pages/ItemDetailPage.jsx:32`, 0,5 s, `Frontend/tailwind.config.js:108`). En la captura el contenedor tiene opacidad 0 y la animación empieza en ese momento, a la vez que `vt-in` de la raíz (0,38 s con 0,05 s de retraso, `Frontend/src/index.css:219`). Con la animación anulada (variante `nofade`), la zona de contenido llega a su luminosidad final hacia los 580 ms del clic; con ella, hacia los 700 ms. En la zona del póster la serie es prácticamente igual con y sin la animación |

### 3.3 Otras causas encontradas

| # | Hallazgo | Evidencia |
|---|---|---|
| C1 | **Pantalla congelada sin respuesta visual.** Mientras dura la actualización de una transición de vista el navegador no pinta, así que el usuario no ve nada entre el clic y el inicio de la animación | Ningún fotograma de *screencast* entre la captura y `ready`: unos 65 ms en escritorio y 270 ms en móvil. INP no lo ve, porque Event Timing termina con el fotograma de la captura (el `click` mide 32-48 ms) |
| C2 | **Descartado: `isolation: auto` en `::view-transition-image-pair(poster)`** (`Frontend/src/index.css:217`). Con él, `mix-blend-mode: plus-lighter` (que el navegador aplica a `old` y `new` durante el fundido) se mezcla con el fondo en lugar de quedarse dentro del par, y podía provocar un destello | Estilos calculados: `plus-lighter` en los dos pseudoelementos e `isolation: auto` en el par. Pero la serie de luminosidad del póster es prácticamente igual con `isolation: isolate` (variante `iso`), así que no se ha podido medir ningún efecto. Se puede volver al valor por defecto por limpieza, pero no es la causa |
| C3 | **Descartado: trabajo del hilo principal durante la animación.** El grupo anima `width` y `height`, que no van en el compositor, y una tarea larga lo haría avanzar a saltos | Como mucho hay un *long animation frame* por transición (en una grabación de escritorio, ninguno), y empieza a los 12-17 ms del clic (64-77 ms en escritorio y 263-290 ms en móvil): es el fotograma de C1. Durante la animación no se ha registrado ninguno |

### 3.4 Propuesta de arreglo

El orden importa: con las dos primeras medidas la transición ya no depende de la red.

1. **Datos iniciales desde la tarjeta (`placeholderData`).** El listado ya trae lo que el póster necesita: la miniatura y `meta` con la proporción (`Backend/app/Http/Resources/ItemListResource.php:28-36`), e `ItemDetailPoster` ya usa `thumb` cuando no hay `banner` (`ItemDetailPoster.jsx:8`). Al hacer clic se guarda el ítem de la tarjeta (en el estado de la navegación o en la caché, con una clave aparte para no tomarlo por la ficha completa), y `useItem` (`Frontend/src/hooks/items/useItemQueries.js:42`) lo devuelve como `placeholderData`. La ficha pinta el póster con la miniatura, que ya está descargada y decodificada, en el primer render. `waitForNewPoster` resuelve al momento y el póster vuela con imagen. Cuando llega la ficha completa, `banner` se pinta encima de la miniatura al cargar, sin quitarla antes (para no repetir el parpadeo). La columna de datos muestra el nombre y la categoría del listado, y el resto, un esqueleto con la altura reservada. No se ha medido con el cambio hecho: lo esperable es que la captura se tome en un fotograma (~16 ms) y que C1 desaparezca.
2. **`img.decode()` antes de la captura.** Dentro de la actualización, después de que aparezca el póster: `await Promise.race([img.decode(), timeout(100)])`. Con la miniatura en caché resuelve casi enseguida; sin ella, el tope evita volver a congelar la pantalla. Así la captura incluye la imagen también con `decoding="async"`.
3. **CSS de la transición.** `html::view-transition-old(poster), html::view-transition-new(poster) { height: 100%; object-fit: cover; }` para que las dos imágenes llenen el grupo (H3, variante `cover` medida); quitar `isolation: auto` (C2); y no aplicar `animate-fade-in` a la ficha cuando se llega con transición (H4), por ejemplo condicionándolo a `html:not([data-vt])` o quitándolo de la ficha.
4. **Precarga al pasar el ratón.** En `pointerenter` y `focus` del enlace de la tarjeta (y en `pointerdown`, que en móvil llega antes que el clic), `queryClient.prefetchQuery` de la ficha y, cuando responda, precarga de la imagen `banner` con `new Image()`. Así el clic encuentra los datos y la imagen grande en la caché. Para no pedir fichas de todo lo que se cruza el ratón, conviene un retraso de intención (del orden de 100 ms, a ajustar) y no repetir lo que ya está en caché. Ahorra lo que tarde la API (55 ms en escritorio, 250 ms en móvil) cuando el ratón se posa sobre la tarjeta al menos ese tiempo antes del clic.
5. **Con el router de datos de React Router 7.** Comprobado en el código instalado (`react-router` 7.18.7, `dist/development/chunk-Z7SQORRT.mjs`): la navegación espera a los *loaders* (`await handleLoaders(...)`, línea 2165) antes de `completeNavigation` (línea 2185), y es al confirmar el estado nuevo cuando el `RouterProvider` llama a `startViewTransition` (líneas 6914 y 6966). Eso cambia tres cosas:
   - Desaparece C1: mientras corre el *loader*, la página antigua se sigue pintando y respondiendo, y se puede mostrar un indicador con `useNavigation`.
   - `posterTransition.js` sobra: `<Link viewTransition>` abre la transición, y `useViewTransitionState(url)` pone `view-transition-name: poster` solo en la tarjeta pulsada.
   - El *loader* de la ficha decide cuánto se espera: con `queryClient.ensureQueryData` la animación empieza cuando hay datos (el retraso del clic es el de la API, pero sin congelar la pantalla), y si además devuelve enseguida cuando hay `placeholderData`, la animación empieza al instante. También puede esperar a `img.decode()` con tope. Es el T1 de la [auditoría del frontend](frontend.md) (§2.5 y §4.4): las medidas 1 a 4 se pueden hacer antes con el router actual y siguen valiendo después.

## 4. Consultas de la API por página

### 4.1 Peticiones y consultas de cada página

Las peticiones de cada página salen del registro de red del navegador (§2). Tiempos en ms del kernel; entre paréntesis, la suma del tiempo de SQL.

| Página | Endpoint | Consultas (frío / caliente) | Tiempo en frío | Tiempo en caliente | Respuesta |
|---|---|---|---|---|---|
| Portada (invitado) | `GET /home` | 25 / 11 | 187 (70) | 37 (30) | 79,5 kB |
| | `GET /users/ranking?page=1` | 3 / 3 | 29 (6) | 8 (6) | 1,9 kB |
| Portada (con sesión) | `GET /home` | 56 / 34 | 288 (229) | 84 (45) | 177 kB |
| Categoría | `GET /categories` | 1 / 1 | 24 (22) | 21 (20) | 3,4 kB |
| | `GET /categories/peliculas/ranking?per_page=12` | 4 / 4 | 27 (24) | 27 (24) | 2,3 kB |
| | `GET /items?category_slug=peliculas&discoverable=1&per_page=20` | 3 / 3 | 30 (22) | 26 (22) | 36,5 kB |
| Explorar | `GET /categories` y `GET /items?category_slug=peliculas&per_page=20` | 1 + 3 | 24 + 27 | 21 + 26 | 3,4 + 36,5 kB |
| Ficha (invitado) | `GET /items/{id}` | 5 / 5 | 15 (10) | 10 (8) | 3,3 kB |
| | `GET /items/{id}/similar` | 5 / 4 | 96 (91) | 11 (8) | 24,7 kB |
| | `GET /items/{id}/comments` | 6 / 6 | 13 (8) | 12 (8) | 3,4 kB |
| Ficha (con sesión) | `GET /items/{id}` y `/similar` | 11 + 11 / 9 + 8 | 19 + 108 | 17 + 21 | 3,3 + 25,2 kB |
| Ranking | `GET /users/ranking?page=1` (con sesión: 9 / 9) | 3 / 3 | 29 | 8 | 1,9 kB |
| Perfil público | `GET /users/{username}` | 7 / 7 | 19 (14) | 20 (14) | 34,9 kB |
| Perfil propio | `GET /profile/minimal`, `/profile` y `/notifications?per_page=10` | 5 + 4 + 4 | 12 + 7 + 9 | 11 + 6 + 8 | 0,2 + 0,3 + 0,1 kB |

Ningún endpoint pasa de 300 ms ni en frío. Lo caro está en tres sitios: la portada en frío (sobre todo con sesión), los similares en frío y las consultas que se repiten en cada petición porque no se cachean (Q1-Q3).

### 4.2 Consultas lentas o repetidas

| # | Dónde | Medida | Causa | Recomendado | Esfuerzo |
|---|---|---|---|---|---|
| Q1 | `Backend/app/Models/Item.php:134` (filtro `category_slug` del listado) | La consulta principal del listado tarda 17-20 ms en cada petición. `EXPLAIN ANALYZE`: lee las 11.642 películas activas por `items_category_id_status_index` y las ordena en memoria (11,5 ms) | El filtro es `whereHas('category', slug = ?)`: `category_id` no se conoce al planificar, así que el índice `(category_id, status, bayes_score)` no sirve para ordenar | Resolver el *slug* a `category_id` (la petición ya busca la categoría) y filtrar por la columna. Con `category_id = '…'`, el mismo `EXPLAIN` usa el índice hacia atrás con un *incremental sort*: **0,3 ms** | S |
| Q2 | `Backend/app/Models/Category.php:76-81` (`withItemCount`), usado sin caché en `GET /categories` (`Backend/app/Http/Controllers/Category/CategoryController.php:36`) y en la portada (`Backend/app/Services/HomeFeedService.php:70-71`, "consulta barata") | 11-23 ms en cada portada y en cada `GET /categories`. `EXPLAIN ANALYZE`: 16,8 ms, cuatro *bitmap heap scans* de unas 6.300 filas | Cuenta en el *heap* todos los ítems activos de cada categoría, porque `deleted_at IS NULL` obliga a leer las filas | Cachear los recuentos unos minutos (cambian poco), o un índice parcial `(category_id, status) WHERE deleted_at IS NULL`: con él, el recuento de una categoría pasa de 8,8 ms (*seq scan*) a **0,9 ms** (*index only scan*), medido en una transacción deshecha en `kudos_perf` | S |
| Q3 | `GET /categories/{slug}/ranking`: `Backend/app/Models/Category.php:104-118` (`paginate`) y `CategoryController.php:96` (`loadItemCount`) | El mismo recuento dos veces en la misma petición (15,7 ms y 5,1 ms), y una tercera en `GET /categories`, que la página pide a la vez | `paginate()` ya cuenta los ítems activos de la categoría para el total, y `loadItemCount()` vuelve a contarlos | Tomar el recuento del total del paginador, o `simplePaginate` si el ranking no necesita el total | S |
| Q4 | Populares por categoría: `Backend/app/Services/OnboardingItemsService.php:46` | En la portada en frío, una consulta por categoría (cuatro) que ordena por `popularity`: la primera 19 ms, el resto 2-5 ms. `EXPLAIN ANALYZE`: *seq scan* de 26.000 filas, 11,5 ms | Es el I3 de la [auditoría del backend](backend.md), ya medido: sin índice que empiece por `(category_id, status, popularity)` | El índice `(category_id, status, popularity)`: con él, **0,09 ms** (medido en una transacción deshecha). Va en la issue de índices de la auditoría del backend | Incluido en esa issue |
| Q5 | Similares: `Backend/app/Services/SimilarItemsService.php:164-176`, cacheados 24 h (`:90`, `Backend/config/discovery.php:45`) | 85-90 ms la primera vez que se abre cada ficha y 11 ms después | La puntuación (géneros, personas y década sobre `attributes`) se calcula fila a fila para todos los ítems de la categoría | Con 26.000 ítems y caché de 24 h, la mayoría de las fichas poco visitadas se abren en frío. No bloquea el póster (se pide en paralelo y no se espera), así que la prioridad es baja: evaluar un prefiltro que pueda usar `items_attributes_gin_idx`, o precalcular los similares en una tarea programada | S (evaluación) |
| Q6 | Portada con sesión: `Backend/app/Services/RecommendationService.php:58-64` | 56 consultas en frío y 34 en caliente: por cada uno de los cinco grupos de "porque te gustó", una consulta de ítems, otra de categorías y otra de los votos del usuario, más la de similares en frío (20-76 ms cada una) | Bucle por grupo: los similares se cachean, pero la hidratación y los votos del usuario no se agrupan | Cargar los ítems y los votos de todos los grupos en una consulta cada uno. Ganancia modesta: en caliente, el SQL de toda la petición suma 45 ms | M |
| Q7 | `GET /users/ranking` con sesión | 9 consultas, con `count(*)` de usuarios y la de perfiles dos veces cada una | La página del usuario se calcula con un segundo paginador | Bajo: 14 ms en total. Sin issue propia | — |

**Nota (13-12-2026, al resolver Q6):** los similares de todos los grupos se cargan en una sola consulta. La categoría se toma del ítem de origen y el voto del usuario no se consulta, porque la misma consulta descarta los ítems que ha votado. Con `kudos_perf`, la portada con sesión baja de 55 / 34 a 41 / 20 consultas y, en caliente, de 81 a 71 ms (41 a 36 ms de SQL). En frío sigue mandando el cálculo de los similares (Q5).

La conexión a PostgreSQL cuesta 5-6 ms por petición (14 ms la primera del proceso). En producción, con PHP-FPM sin conexiones persistentes, se paga en cada petición.

### 4.3 Similares en frío (Q5)

Evaluación del 13-12-2026 sobre `main` (`e158c52`), en una copia de `kudos_perf` y con el método de [backend/rendimiento.md](../backend/rendimiento.md). Se han comparado las dos opciones propuestas en Q5 y una tercera que salió al leer el plan de la consulta.

**De dónde sale el coste.** `EXPLAIN (ANALYZE)` de la consulta actual con una película: el índice `(category_id, status, quality_score)` devuelve las 11.642 películas elegibles en 0,7 ms, y el resto de los 60 ms es calcular la puntuación fila a fila. Casi todo es el término de géneros, una subconsulta por candidato (`jsonb_array_elements_text` y un `IN` con los géneros del origen) que además se evalúa dos veces, en el `WHERE` y en el `ORDER BY`. La década, que no está en `attributes`, la cumple ya una sexta parte de la categoría.

**Las variantes.** Con 40 ítems elegibles por categoría (los primeros por `md5(id)`), la mediana de tres ejecuciones de la consulta de cada ítem, sin caché de Redis. "Idénticas" es cuántas listas de 60 IDs coinciden en contenido y orden con la actual:

| Variante | Películas | Series | Videojuegos | Destinos | Idénticas |
|---|---|---|---|---|---|
| Actual | 54,3 ms (p90 61,7) | 24,2 (25,1) | 17,5 (18,5) | 1,3 (1,9) | — |
| **Prefiltro GIN:** `attributes @> '{"genres": ["…"]}'` por cada género y persona del origen, unidos con `OR` | 22,6 (75,9) | 22,7 (58,4) | 19,2 (21,5) | 0,4 (0,6) | 122 de 160: en destinos, 2 de 40 |
| Prefiltro GIN más la década por `released_at` (para no perder los que solo comparten década) | 42,1 (63,6) | 23,1 (24,5) | 18,6 (26,5) | 0,9 (1,0) | 160 de 160 |
| **Puntuación reescrita:** un `jsonb_exists` por género del origen en lugar de la subconsulta | **12,6 (19,2)** | **8,8 (10,1)** | **5,3 (6,6)** | 1,3 (1,5) | **160 de 160** |
| Puntuación reescrita más el prefiltro GIN | 8,8 (17,9) | 9,2 (11,1) | 6,9 (9,2) | 0,4 (0,8) | 122 de 160 |

- **El prefiltro GIN no compensa.** Los géneros no filtran: cada ítem comparte alguno con una parte grande de su categoría, y no solo por los clones de `kudos_perf`. Entre los ítems reales de la base (sin clonar), un ítem comparte algún género con el 35 % de las películas, el 56 % de las series y el 74 % de los videojuegos de media. Con tantas coincidencias, el `BitmapOr` de cuatro o cinco búsquedas en el índice cuesta más de lo que ahorra: mejora la mediana de películas, pero empeora el p90 (76 ms, peor que ahora) y no gana nada en series ni videojuegos. Además cambia el resultado si no se cuida: quita los candidatos que solo comparten década, y en destinos, que no tienen géneros ni personas, deja la lista casi vacía. Si se añade la década para que el resultado sea el mismo, el planificador ya no usa el índice GIN.
- **El cálculo programado no compensa.** Una pasada por los 24.179 ítems elegibles, guardando cada lista en Redis como hace `similarIds()`, tarda **900 s** con la consulta actual (661 en películas) y **258 s** con la puntuación reescrita, y ocupa **74 MB** de Redis (24.179 claves de unos 2,9 KB). Eso es más que los 64 MB de `maxmemory` de producción: es el peor caso de M4 de la [auditoría de memoria](memoria.md), pero provocado cada día por la propia tarea, con la expulsión de claves que eso supone. Guardarlo en una tabla (unos 1,45 millones de filas) evitaría Redis a cambio de una migración, una tarea que reescribe la tabla cada día y una lista que se queda vieja al importar o editar ítems, igual que ahora la caché. Todo para ahorrar unos 50 ms en la primera visita de una petición que no bloquea el póster (§4.1).
- **La puntuación reescrita sí compensa.** Da las mismas listas en todas las fichas de la muestra y divide el cálculo entre 3 y 4 en las tres categorías con géneros. Es un cambio de unas líneas en `computeSimilarIds()`, y los 13 tests de `--filter=Similar` pasan con él. En la ruta completa (`count-queries.php --only='Similares'`, ficha más popular de películas), en frío pasa de 108 ms (83 de SQL) a **51 ms (29 de SQL)** sin sesión, y de 106 a 56 ms con sesión; en caliente no cambia (12 ms). Para que el resultado no cambie, los géneros del candidato tienen que seguir pasando por `jsonArraySql()`, porque `jsonb_exists` sobre un texto o un objeto daría coincidencias falsas.

**Recomendación:** reescribir la puntuación de géneros (issue #296) y descartar el prefiltro GIN y el cálculo programado. Si algún día los similares tienen que salir siempre en caliente, la pasada programada con la consulta reescrita (unos 4 minutos) es viable, pero antes hay que resolver la memoria de Redis (M4).

## 5. Métricas web

### 5.1 Resultados

Mediana de cinco cargas en frío. LCP en ms. En el escritorio local, sin limitar la red, LCP es siempre de 88-228 ms y solo sirve para ver qué elemento es; el perfil móvil es el que cuenta.

| Página | LCP móvil | Elemento LCP | CLS escritorio | CLS móvil | Origen del CLS |
|---|---|---|---|---|---|
| Portada | 4.328 | Miniatura de la primera tarjeta | 0,0008 | 0,0003 | — |
| Categoría | 2.132 | Texto de la cabecera | 0,070 | 0,318 | El esqueleto del ranking no mide lo mismo que el ranking |
| Explorar | 3.472 | Miniatura de la primera tarjeta | 0,437 | 0,378 | Pie de página |
| Ficha | 3.624 | Póster (`banner`) | 0,145 | 0,214 | Pie de página |
| Ranking | 1.852 | Texto | 0,011 | 0,001 | — |
| Perfil público | 3.416 | Miniatura de una tarjeta | 0,268 | 0,236 | Pie de página |
| Perfil propio | 2.076 | Texto | 0,050 | 0,450 | Pie de página |

**Nota (12-12-2026, al resolver W1):** en la categoría, el origen no era el esqueleto del ranking (por debajo de la primera pantalla), sino el de la cabecera, sin las tarjetas de `ActionMenu`, y el de la fila de destacados, más bajo que la fila.

Umbrales de Core Web Vitals: LCP bueno hasta 2,5 s; CLS bueno hasta 0,1 y malo por encima de 0,25.

**INP aproximado.** Escribir en el buscador de la cabecera (solo en escritorio, donde está a la vista) da 16 ms en todas las páginas. El clic en una tarjeta da 40-48 ms en escritorio y 32-40 ms en móvil, pero la pantalla no cambia hasta 65-285 ms después (§3.3, C1).

**Cascada de la portada en móvil:** primer pintado a los 1.876 ms (el JavaScript: 261 kB transferidos; el tamaño del *bundle* es el §3 de la [auditoría del frontend](frontend.md)) → `GET /home` de 1.905 a 3.324 ms (79,5 kB sin comprimir) → la miniatura LCP de 3.432 a 4.318 ms (27 kB, compitiendo con otras 18 imágenes, 556 kB en total). **Ficha en móvil:** `GET /items/{id}` de 1.880 a 2.130 ms → `banner` de 2.135 a 3.611 ms (116 kB).

### 5.2 Hallazgos y recomendaciones

| # | Dónde | Medida | Recomendado | Impacto | Esfuerzo |
|---|---|---|---|---|---|
| W1 | Pie de página (`Frontend/src/components/layout/Footer.jsx:16`, `mt-auto` en una columna `min-h-dvh`, `Frontend/src/App.jsx:33`) y estados de carga de `min-h-state` (60vh, `Frontend/tailwind.config.js:166`; en la ficha, `Frontend/src/pages/ItemDetailPage.jsx:52`) | CLS de 0,14 a 0,45 en cinco páginas, siempre por el pie | Que el estado de carga ocupe al menos el alto de la ventana, o que el `<main>` reserve `min-height` mientras carga, para que el pie no entre en la primera pantalla. Mejor aún, esqueletos con la altura del contenido; en la categoría, corregir el alto del esqueleto del ranking (`Frontend/src/components/ui/skeletons/RankingSkeleton.jsx:8`) | CLS de "malo" a "bueno" | S |
| W2 | Imágenes de la primera pantalla | La miniatura LCP de la portada empieza a bajar 108 ms después de que responda `/home` y compite con otras 18 | Es el I1-I2 de la [auditoría del frontend](frontend.md): `fetchpriority="high"` en la primera tarjeta y en el póster de la ficha, y `loading="eager"` en la primera fila. Con esta medida ya se ve dónde actúa: en el tramo de 886 ms que tarda la miniatura de 27 kB | LCP de la portada, la exploración y el perfil | S |
| W3 | Póster de la ficha: `banner` (`Backend/app/Services/Media/MediaManager.php:34`, hasta 1280 px; los originales se reducen sin ampliar, `Backend/app/Services/Media/InterventionImageProcessor.php:54`) | El póster se ve a 360 px de ancho en escritorio y a 256 px en móvil. Tamaño en disco de cada variante (mediana): películas 31 / 56 kB (`thumb` / `banner`), series 30 / 53, videojuegos 16 / 73, destinos 23 / 225 | `srcset="…-thumb.webp 400w, …-banner.webp {ancho}w"` con `sizes="(min-width: 1024px) 360px, 256px"`. En escritorio a 1 ppp el navegador elige `thumb`, que ya está en la caché desde la tarjeta: arregla también H1 sin esperar. A 2 ppp o más se queda con `banner`. Una variante intermedia de unos 800 px para los destinos (1280 px para 256 px en móvil) se evaluó en §5.3 y el humano la descartó (#299, cerrada): solo ahorra en los destinos, y `banner` se queda en 1280 px porque también es el `og:image` | LCP de la ficha y transición | S (el `srcset`) |
| W4 | Formato | Todas las variantes son WebP con calidad 80 | AVIF no se ha medido: antes habría que comprobar que el codificador de la imagen de PHP lo admite. Por debajo de W1-W3 en prioridad | Bajo | — |
| W5 | Compresión del JSON | `Backend/docker/prod/nginx.conf` no activa gzip, y en la imagen `kudos-web` local `gzip on` está comentado. El nginx del VPS no se ha comprobado (R10). Con `gzip -6`, `GET /home` pasa de 79,5 a 12,9 kB, `/home` con sesión de 177 a 21 kB y el listado de 36,5 a 4,3 kB. Las proporciones están infladas por los datos clonados (§2), pero en la portada móvil `/home` tarda 1,4 s en llegar | Activar `gzip` con `gzip_types application/json` en el nginx interno. El humano comprueba el del VPS | LCP de todas las páginas que esperan a la API | S |

### 5.3 Variante intermedia de la imagen (W3)

Evaluación del 14-12-2026 sobre `main` (`79640a0`), con el `srcset` del póster ya puesto (`thumb 400w, banner {ancho}w`, `sizes="(min-width: 1024px) 360px, 256px"`). La variante de 800 px se ha generado con `InterventionImageProcessor` (WebP con calidad 80, sin ampliar) en una carpeta aparte de `storage/`, que se borró al terminar. Los bytes y el LCP se han medido con [frontend/rendimiento.md](../frontend/rendimiento.md) contra la API de Sail (`kudos_db`: los 125 ítems reales, cuyas imágenes son las mismas que las de los clones de `kudos_perf`) y con `main` como referencia, en los perfiles de escritorio, tableta (820 × 1180 a 2 ppp, sin limitar) y móvil.

**Qué necesita cada perfil.** El póster pide 360 px en escritorio y 256 px por debajo de `lg`. Por eso en escritorio a 1 ppp basta `thumb`, y no cambia nada. En la tableta hacen falta 512 px, en el móvil 672 px y en un escritorio a 2 ppp 720 px (este último no se ha medido). En los tres casos `thumb` se queda corta y hoy se elige `banner`. Una variante de 800 px cubre todos esos casos, hasta 3 ppp en el móvil (768 px).

**Cuánto se ahorra por categoría.** Primera imagen de cada ítem activo de `kudos_db`, mediana en kB:

| Categoría | Ítems | Ancho del original | `thumb` | `banner` | 800 px | Póster en el móvil y la tableta |
|---|---|---|---|---|---|---|
| Destinos | 62 | 1.280 (604-1.280) | 23,3 | 233,0 | 85,7 | **−63 %** |
| Videojuegos | 42 | 810 (810-813) | 31,3 | 92,2 | 77,3 | −14 %, casi todo por recodificar |
| Películas | 11 | 780 | 27,3 | 88,1 | — | Ninguno: `banner` ya mide 780 px |
| Series | 10 | 780 | 22,3 | 66,9 | — | Ninguno: `banner` ya mide 780 px |

Los originales no se guardan, así que la variante sale de `banner`. Para descontar lo que se ahorra solo por recodificar, la columna de 800 px es `banner` × (800 px / `banner` recodificado a su mismo ancho). En películas y series las dos son la misma imagen: el `srcset` descarta los anchos repetidos y nunca la ofrecería. Los videojuegos pasan de 810 a 800 px, un 2,5 % de píxeles: el 14 % sale de reescalar y recodificar, no del tamaño.

En el navegador, con la variante en el `srcset` del póster (kB de imagen de toda la carga, mediana de tres):

| Ficha | Escritorio | Tableta | Móvil |
|---|---|---|---|
| Destino | 21 → 21 | 231 → **77** | 231 → **77** |
| Videojuego | 439 → 439 | 504 → 481 | 337 → 314 |
| Película | 348 → 348 | 408 → 408 | 291 → 291 |
| Serie | 152 → 152 | 201 → 201 | 201 → 201 |

En el móvil, el LCP de la ficha del destino (cinco cargas) pasa de **4.032 a 3.236 ms**. La descarga del póster baja de 2.213 a 1.418 ms.

**Las tarjetas.** El ancho de las tarjetas sale de `ITEM_GRID_CLASSES` y de `--grid-auto-columns-row*`. Se ha medido con `sizes="(min-width: 1248px) 179px, (min-width: 1024px) calc((100vw - 128px) / 6), (min-width: 768px) calc((100vw - 96px) / 4), (min-width: 640px) calc((100vw - 56px) / 3), calc((100vw - 44px) / 2)"` y `srcset="thumb 400w, 800 px 800w, banner {ancho}w"`:

- **Escritorio:** tarjetas de 179 px a 1 ppp. Elige `thumb`.
- **Tableta:** filas de 168 px y rejilla de 181 px a 2 ppp, es decir, 337-362 px. Elige `thumb`.
- **Móvil:** filas de 155 px y rejilla de 184 px a 2,625 ppp, es decir, 407-483 px. `thumb` se queda corta por poco, y el navegador elige la de 800 px. En películas y series esa variante no existe, así que elige `banner`, de 780 px.

| Página (kB de imagen) | Escritorio | Tableta | Móvil |
|---|---|---|---|
| Portada | 888 → 888 | 888 → 888 | 568 → **1.818** (×3,2) |
| Listado de películas (`/peliculas/explore`) | 348 → 348 | 348 → 348 | 309 → **1.029** |
| Listado de destinos (`/destinos/explore`) | 477 → 477 | 477 → 477 | 250 → **899** |

Con solo `thumb` y `banner`, la portada en el móvil llegaba a unos 2.223 kB. La variante intermedia apenas lo arregla, porque en películas y series no existe. `thumb` ya da el 98 % de la densidad que piden las filas y el 83 % de la que pide la rejilla. Triplicar los bytes en el perfil que tiene la red más lenta no compensa por esa diferencia.

Si se quiere más nitidez en el móvil, sale más barato subir `thumb` a unos 480 px que poner `srcset` (no se ha medido). Los destinos son un caso aparte: son apaisados y la tarjeta los recorta a 2:3 (`object-cover`). `thumb` les da 267 px de alto para 232 px de tarjeta, una densidad de 1,15 en un móvil de 2,625 ppp. Un `srcset` con descriptores `w` no lo tiene en cuenta, porque elige por el ancho. Para mejorarlos haría falta una miniatura recortada en vertical.

**Coste de regenerar las imágenes.** Generar la variante a partir de `banner` tarda, de mediana por imagen, 79 ms en destinos (p90 102), 58 ms en videojuegos y 42 ms en películas y series. Las 2.192 imágenes `banner` de las cuatro categorías que hay en el disco local se procesan en 107 s con un solo proceso. Si la variante solo se crea cuando el original mide más de 960 px (por debajo no compensa), solo entran los destinos y alguna captura ancha. Con el volumen de la auditoría (2.000 destinos) serían unos 3 minutos y unos 170 MB más en disco (86 kB por destino, el 37 % de su `banner`). Volver a descargar los originales no hace falta y dependería de APIs externas. Habría que cambiar, además, la variante del contrato (`ItemListResource`, `ItemDetailResource` y los de propuestas), `MediaManager`, la comprobación de `DownloadItemImagesJob` (que no debería volver a descargar lo que ya tiene) y `VARIANT_MAX_WIDTHS` en el frontend.

**Decisión: no se hace.** Se propusieron dos caminos (issue #299): una variante de 800 px solo para las imágenes de más de 960 px, añadida al `srcset` del póster, o bajar `banner` de 1.280 a 800 px. El humano descartó los dos y cerró la issue. Con el catálogo actual, el beneficio se limita a las fichas de los destinos. Además, `banner` es el `og:image` de las fichas (`Frontend/api/_lib/seo.js`), así que conviene que siga por encima de 1.200 px. Las tarjetas se quedan con `thumb`, sin `srcset`.

## 6. Lo que ya está bien

- **La API es rápida con 26.000 ítems.** Ningún endpoint de estas páginas pasa de 300 ms en frío ni de 90 ms en caliente, y la mayoría se queda en 10-30 ms.
- **La caché de Redis funciona donde está:** la portada para invitados baja de 25 a 11 consultas y de 187 a 37 ms; los similares, de 96 a 11 ms.
- **Las peticiones de cada página salen en paralelo** (la ficha pide los datos y los similares a la vez, y los comentarios en cuanto se pinta), y la transición solo espera a `GET /items/{id}`.
- **Las miniaturas están bien dimensionadas** para la tarjeta (400 px para 179 px de ancho en escritorio), y todas las imágenes son WebP y se sirven con `expires 30d` (`Backend/docker/prod/nginx.conf:30`).
- **La transición respeta `prefers-reduced-motion`** y no hay tareas largas durante la animación (§3.3, C3).

## 7. Issues propuestas para la etapa 2

Ordenadas por prioridad: primero lo que arregla el problema que motivó la auditoría y lo que da más con menos esfuerzo.

| Prioridad | Issue propuesta | Hallazgos | Esfuerzo | Depende de |
|---|---|---|---|---|
| 1 | **Frontend: transición del póster sin hueco.** El ítem de la tarjeta como `placeholderData` de la ficha, `banner` encima de la miniatura sin quitarla, `img.decode()` con tope antes de la captura, `height: 100%; object-fit: cover` en `old/new(poster)`, sin `isolation: auto` y sin `animate-fade-in` al llegar con transición | H1-H4, C1, C2 | M | — |
| 2 | **Frontend: el pie de página no salta al cargar.** Altura reservada en los estados de carga y esqueleto del ranking de categoría con la altura real | W1 | S | — |
| 3 | **Backend: listado por `category_id` y recuentos de categoría.** Filtrar el listado por la columna, quitar el recuento duplicado del ranking y cachear los recuentos o añadir el índice parcial | Q1-Q3 | S | — |
| 4 | **Infra: compresión del JSON de la API.** `gzip` para `application/json` en el nginx interno; el humano comprueba el del VPS | W5 | S | — |
| 5 | **Frontend: precarga de la ficha al pasar el ratón.** `prefetchQuery` y precarga de `banner` en `pointerenter`, `focus` y `pointerdown`, con retraso de intención | §3.4 punto 4 | S | 1 |
| 6 | **Frontend: `srcset` y `sizes` en el póster de la ficha.** Ampliación de la issue 12 de la [auditoría del frontend](frontend.md) (allí, en las tarjetas); se puede hacer junto a su issue 3 (`fetchpriority`) | W2, W3 | S | 1 |
| 7 | **Backend: índice por popularidad.** Ya está en la issue 6 de la [auditoría del backend](backend.md); esta auditoría aporta la medida (11,5 → 0,09 ms) | Q4 | Incluido | — |
| 8 | **Backend: seeder de volumen y script de medición.** Versionar la ampliación de datos de §2 (solo en local, como `VoteSeeder`) y el script de consultas, para repetir esta auditoría después de cada cambio | §2 | S | — |
| 9 | **Backend: portada con sesión en menos consultas.** Agrupar la hidratación y los votos del usuario de los grupos de recomendaciones | Q6 | M | 8 |
| 10 | **Backend: evaluar los similares en frío.** Prefiltro con el índice GIN de `attributes` o cálculo programado. Evaluado en §4.3: ninguno de los dos compensa, y la puntuación de géneros reescrita (#296) baja el cálculo en frío entre 3 y 4 veces | Q5 | S (evaluación) | 8 |
| 11 | **Backend: variante de imagen intermedia (unos 800 px).** Evaluar el ahorro en destinos y videojuegos frente al coste de regenerar las imágenes. Evaluada en §5.3 y descartada por el humano (#299, cerrada): el ahorro se limita a los destinos, `banner` sigue siendo el `og:image` y en las tarjetas triplica los bytes en el móvil | W3 | M | 6 |

El router de datos (issue 9 de la [auditoría del frontend](frontend.md)) no necesita issue nueva: cuando se haga, `posterTransition.js` se sustituye por `<Link viewTransition>` y el *loader* de la ficha, como se describe en §3.4 (punto 5), conservando lo de las issues 1 y 5.

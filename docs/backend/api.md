# Contrato JSON de la API

Este documento define el contrato de respuesta para consumo de frontend.

La fuente de verdad son `routes/*.php` y `bootstrap/app.php`. La lista completa de rutas se obtiene con `./vendor/bin/sail artisan route:list --path=api` (desde `Backend/`).

La especificación OpenAPI de cada ruta (parámetros, cuerpos y respuestas) se genera desde el código con Scramble: en local, en `/docs/api`; publicada, en GitHub Pages. Este documento recoge las convenciones comunes y los casos que la especificación no explica.

## 1) Respuestas exitosas

### Mutaciones (`POST`, `PUT`, `PATCH`, `DELETE`)

```json
{
  "message": "Texto descriptivo en español",
  "data": {},
  "meta": {}
}
```

- `message`: obligatorio.
- `data`: opcional (no aplica en algunas eliminaciones).
- `meta`: opcional (flags, totales, estado idempotente, etc.).

### Listados

```json
{
  "data": [],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 10,
    "total": 0
  },
  "links": {
    "first": null,
    "last": null,
    "prev": null,
    "next": null
  }
}
```

- `meta` y `links` son opcionales según endpoint.
- `GET /api/activity` pagina por cursor: su `meta` solo lleva `per_page` y `next_cursor`, que se manda en `?cursor=` para pedir la página siguiente y es `null` en la última.

### Sin contenido

Cuando no hay recurso que devolver por diseño de flujo, se usa `204 No Content` sin body.

## 2) Respuestas de error

```json
{
  "error": {
    "code": "validation_error",
    "message": "La solicitud contiene errores de validación.",
    "details": {
      "campo": ["Mensaje en español"]
    }
  }
}
```

Campos:
- `error.code`: identificador técnico estable.
- `error.message`: mensaje legible en español.
- `error.details`: opcional (normalmente en validación).

Códigos usados:

| HTTP | `code` | Cuándo |
|---|---|---|
| 401 | `unauthenticated` | No hay sesión o ha caducado. |
| 403 | `forbidden` | El usuario no tiene permiso para la acción. |
| 404 | `not_found` | El recurso no existe: un modelo que no se encuentra (con un mensaje por modelo) o una *policy* que lo oculta con `Response::denyAsNotFound`. |
| 404 | `route_not_found` | Solo cuando la ruta no existe. |
| 405 | `method_not_allowed` | El método HTTP no está permitido en esa ruta. |
| 409 | `conflict` | Conflicto con el estado actual del recurso. |
| 409 | `already_authenticated` | Una ruta de invitado (login, registro o contraseña) con una sesión abierta. |
| 422 | `validation_error` | La petición no pasa la validación (`details` por campo). |
| 422 | `columns_not_recognized` | `POST /imports` no sabe qué columnas son el título y la nota (`details`: `columns` y `sample`, tres filas). Se vuelve a enviar el archivo con `columns[title]`, `columns[rating]` y, si las hay, `columns[year]` y `columns[category]` (posiciones desde 0). |
| 429 | `too_many_requests` | Límite de peticiones superado; la respuesta trae la cabecera `Retry-After`. |
| 500 | `server_error` | Error inesperado; `details` solo se incluye en los entornos `local` y `testing`. |
| 503 | `service_unavailable` | `GET /api/health`: falla alguna dependencia. |
| 503 | `catalog_unavailable` | El catálogo externo no está disponible (búsqueda e importación). |

## 3) Reglas de votación

### `POST /api/votes`

- Crea una interacción. `type` es `vote`, `want` o `not_interested`; cualquier otro valor responde `422`.
- La nota es obligatoria con `vote` y está prohibida con `want` y `not_interested`. Va en `rating`, un entero de 0 a 100.
- Un `rating` de 0 es una nota válida. Sin nota, `rating` es `null`.
- Es idempotente por (`user_id`, `item_id`):
  - si la interacción ya existe, responde `200` sin mutar.
  - si se crea nueva, responde `201`.
- Un ítem borrado (*soft delete*) responde `422` `validation_error` con `details.item_id` ("El ítem no existe o ya no está disponible."), aunque ya hubiera una interacción. Un ítem inactivo responde `403` `forbidden`, y uno de una categoría inactiva, `404` `not_found`.

`data` lleva el ítem en `item`, igual que en `GET /api/votes/my-votes` pero sin su `category`. También en `PUT /api/votes/{vote}`.

`meta` trae los kudos (abajo), `vote_type`, `was_existing`, `idempotent_hit` y `reason` (`already_voted`, `already_wanted` o `already_skipped`, este último para `not_interested`; `null` si se crea).

#### Kudos en `meta`

Las acciones con recompensa dicen lo que se ha ganado con la petición: `POST /api/votes`, `PUT /api/votes/{vote}`, `POST /api/items/{item}/comments`, `PUT /api/profile`, `PUT /api/profile/lists/{list}`, `POST /api/profile/lists/{list}/items`, `POST /api/connections/{user}` y `POST /api/comparisons/{code}/connection`.

- `total_kudos`: el total de la persona después de la petición.
- `kudos_awarded`: la suma de lo ganado; 0 si nada.
- `kudos_rewards`: una entrada por recompensa, `{ "reason": "first_rating_in_category", "label": "Primera valoración en Series", "kudos_amount": 50 }`, o `[]`. `label` es el motivo ya redactado. Un motivo puede repetirse (dos hitos a la vez). Los motivos, en [dominios.md](dominios.md) («Kudos»).

#### «Tus kudos»

Solo los propios: ninguna ruta da los de otra persona.

- **`GET /api/profile/kudos?page=`:** los movimientos, del más reciente al más antiguo. Cada uno lleva `id`, `reason`, `label`, `kudos_amount`, `created_at` y `subject`, lo que lo dio, o `null` si no lo hay, ya no existe o ya no se puede ver:
  - `{ "type": "item", "id", "name", "category_slug" }`
  - `{ "type": "list", "name", "slug" }`
  - `{ "type": "user", "name", "username" }`: solo mientras dure la conexión. `username` es `null` si su perfil es privado.
- **`GET /api/profile/kudos/rewards`:** `rewards`, todas las recompensas con su nombre, su descripción y sus kudos (`max_kudos_amount` si varían), y `next_milestone`, el siguiente hito de valoraciones, o `null`. `progress` (`{ "current", "goal" }`) solo va en las que se acaban, y cuenta también lo hecho antes de que existiera la recompensa.

#### Nivel e insignias

| Campo | Dónde | Forma |
|---|---|---|
| `level` | `GET` y `PUT /api/profile`, `GET /api/users/{username}` y cada fila de `GET /api/users/ranking` | `{ "number": 2, "name": "Aficionado", "min_kudos": 500 }` |
| `next_level` | Solo el perfil propio | Como `level`, con `missing_kudos`; `null` en el último nivel |
| `badges` | Perfil propio | Las ocho, en el orden en el que se enseñan. `earned_at` es `null` en las que faltan y `progress`, en las ganadas |
| `badges` | `GET /api/users/{username}` | Solo las ganadas, primero la más reciente, sin `progress` ni `earned_at`: con la fecha se sabría quién ha conectado con quién, porque «Alma gemela» llega a la vez a las dos personas |
| `badges` | `GET /api/profile/export` | Solo las ganadas, sin `progress` |

```json
{
  "key": "globetrotter",
  "name": "Trotamundos",
  "description": "Valora 25 destinos.",
  "earned_at": null,
  "progress": { "current": 12, "goal": 25 }
}
```

- `current` nunca pasa de `goal`. En `all_rounder`, `goal` es la suma de todas las categorías (40 con cuatro) y lo que sobra en una no cuenta para otra.
- Los avisos son de tipo `badge_earned` (con `badge`, la clave) y `level_reached` (con `level`, el número).

Ejemplo `200` idempotente (un `not_interested` repetido):

```json
{
  "message": "La interacción ya estaba registrada para este item.",
  "data": {
    "id": "...",
    "type": "not_interested",
    "rating": null,
    "item_id": "...",
    "voted_at": "2026-03-17T12:00:00Z",
    "item": { "id": "...", "name": "...", "images": [], "category_id": "...", "released_at": "2024-05-10" }
  },
  "meta": {
    "total_kudos": 0,
    "kudos_awarded": 0,
    "kudos_rewards": [],
    "vote_type": "not_interested",
    "was_existing": true,
    "idempotent_hit": true,
    "reason": "already_skipped"
  }
}
```

### `PUT /api/votes/{vote}`

- `type` es opcional: si falta, se mantiene el tipo actual (`vote`, `want` o `not_interested`).
- De `vote` a `vote`: cambia la nota (`rating`, opcional; si no llega, se conserva) y recalcula la media, sin kudos.
- De `want` o `not_interested` a `vote`: hace falta `type: "vote"` y la nota (`rating`, obligatoria); la guarda y puede dar kudos. Enviar solo la nota sobre un `want` responde `422`.
- Entre `want` y `not_interested` no hay nota ni efectos (la nota está prohibida).
- De `vote` a otro tipo se rechaza con `422`: hay que borrar el voto y crearlo de nuevo.
- Si el ítem está borrado o inactivo, responde `422` con `details.vote`.
- `meta`: los kudos (arriba) y `vote_type`.

`POST` y `PUT` comparten un límite por minuto (`429`).

### `GET /api/votes/my-votes`

- Requiere autenticación.
- Lista las interacciones del usuario autenticado con paginación.
- Filtros soportados: `type` (`vote`, `want` o `not_interested`), `category_slug`, `search`, `available_on`, `exclude_item_id` y `per_page` (de 1 a 100, 15 por defecto).
- `available_on` (`AAAA-MM-DD`) deja solo los ítems que se pueden abrir y ya han salido en esa fecha; los que no tienen fecha de lanzamiento cuentan como disponibles.
- Orden: `created_at` descendente y, en empate, `id` descendente. Con `search`, por exactitud (§10). Con `random=1` se baraja en cada petición: sirve para sacar una muestra de la primera página, no para paginar.

Respuesta `200`:

```json
{
  "data": [
    {
      "id": "...",
      "type": "vote",
      "rating": 80,
      "item_id": "...",
      "voted_at": "2026-03-17T12:00:00Z",
      "item": {
        "id": "...",
        "name": "...",
        "images": [],
        "category_id": "...",
        "released_at": "2024-05-10",
        "category": { "id": "...", "name": "...", "slug": "..." }
      }
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1
  },
  "links": {
    "first": "...",
    "last": "...",
    "prev": null,
    "next": null
  }
}
```

## 4) Siguiente item de votación

### `GET /api/categories/{category}/next-item`

- Requiere autenticación.
- Excluye los ítems con los que el usuario ya ha interactuado (cualquier tipo: `vote`, `want` o `not_interested`).
- Los ítems salen de un lote cacheado por usuario y categoría, ordenado por popularidad, novedad, calidad de la ficha y algo de azar.
- Mientras el usuario no vote el ítem servido, las peticiones siguientes devuelven el mismo.
- Si no quedan candidatos, responde `204`.
- `meta.remaining` es lo que queda del lote cacheado tras servir este ítem (máximo 49), no lo que le queda al usuario.
- `meta.remaining_total` es el total real que le queda por votar en la categoría, **incluido el ítem servido** (activos, descubribles, sin borrar y sin voto suyo, de cualquier tipo). No se cachea: se cuenta en cada petición.

Respuesta `200`:

```json
{
  "data": {
    "id": "...",
    "name": "..."
  },
  "meta": {
    "remaining": 3,
    "remaining_total": 1234
  }
}
```

## 5) Nombre de usuario y correo

### `PUT /api/profile`

- `username` y `email` sirven para iniciar sesión: si alguno cambia, `password` (la contraseña actual) es obligatorio. Si falta o no es correcta, `422` con el error en `details.password`.
- `email` es opcional y único, y se guarda en minúsculas. `null` o una cadena vacía lo borran.
- `email` solo sale en las respuestas a su dueño (`login`, `profile` y `profile/export`) y en las de administración. `GET /api/users/{username}` nunca lo incluye.
- `watch_provider_ids` son ids de `GET /api/watch-providers`, los mismos que admite `GET /api/items?watch_providers[]=8`. Tampoco salen en `GET /api/users/{username}`.
- `getting_started_dismissed` cierra «Completa tu Kudos» de la portada. `social_settings_decided` se envía para dejar desactivadas las funciones sociales; cambiar cualquiera de ellas también lo pone a `true`.
- `push_connections`, `push_messages` y `push_releases`: qué avisos llegan a los dispositivos (§13). `push_offer_dismissed`: no volver a ofrecer activarlos.

## 6) Grupos de rutas

`routes/api.php` agrupa las rutas por el acceso que exigen, con un archivo de `routes/api/` para cada grupo:

- **Públicas** (`public.php`, `auth.optional`): con la cookie de sesión, los recursos conocen al usuario; sin ella, es un invitado. Por ejemplo, `categories`, `items` y `home`.
- **Autenticadas** (`user.php`; `auth:sanctum`, `not_banned`): requieren sesión y que el usuario no esté suspendido. Por ejemplo, `votes`, `imports`, `profile` y `catalog`.
- **Administración** (`admin.php`, las anteriores más `admin`): por ejemplo, `admin/items`, `admin/users` y `admin/reports`.

`routes/api/auth.php` reúne el registro, el inicio y cierre de sesión y la recuperación de la cuenta con su código.

`POST /api/register` deja abierta la sesión de la cuenta nueva, sin «Recordarme». Responde 201 con `data.user`, el mismo que en `POST /api/login`, y `data.recovery_code`, que no se vuelve a enseñar.

## 7) Ficha de un ítem

### `GET /api/items/{item}`

El mismo recurso (`ItemDetailResource`) lo usan también `GET /api/categories/{category}/next-item`, la creación de un ítem, las respuestas de administración de ítems y las del catálogo, así que el reparto de notas va en todas.

Con sesión, `can_recommend` dice si se puede recomendar por el chat: la ficha está activa y hay al menos una conexión con efecto.

`rating_avg` es la media de 0 a 100 con un decimal, o `null` si el ítem no tiene votos.

`rating_distribution` es el reparto de los votos con nota en diez tramos de la escala de 0 a 100: entradas `{min, max, count}` en orden ascendente (0–9, 10–19 … 90–100), con los tramos sin votos a 0.

`gallery` es una lista de hasta 10 imágenes `{thumb, large}` con las URL del CDN de la fuente (vacía si no hay). En un destino son fotos de Commons y cada una lleva además su crédito, `{license, license_url, author, source_url}`, que hay que mostrar ([cumplimiento](../legal/cumplimiento.md) §1). `trailer` es `{youtube_id, name, language}` o `null`. Los listados no llevan ninguno de los dos, solo `has_gallery`: la ficha arranca con el ítem de la tarjeta y así guarda el sitio de las miniaturas. La excepción es `GET /api/onboarding/items`, que añade `gallery` para que el título se reconozca sin abrir su ficha; sin las fotos que exigen crédito, porque esa pantalla no lo enseña.

`landmarks` es una lista de hasta 12 lugares de interés de un destino, `{name, is_world_heritage, wikipedia_url, image_url, license, license_url, author, source_url}`, vacía si no hay. `wikipedia_url`, `license_url` y `author` pueden ser `null`, y `source_url` es la página de la foto en Commons. Los listados no la llevan.

`watch_providers` dice dónde ver una película o serie en España: `{link, subscription, free, rent, buy}`, con listas de `{id, name, logo_url}` (vacías si no hay; `logo_url` puede ser `null`), o `null` si no está en ninguna plataforma. `link` es la página de TMDB con las opciones. Quien lo muestre tiene que citar a JustWatch ([cumplimiento](../legal/cumplimiento.md) §1). Los listados no lo llevan.

`climate` es el clima de un destino, `{temperatures, precipitation, period, version, accessed_on}`, o `null` si no se conoce: dos listas de 12 medias, de enero a diciembre, en °C y en mm al mes, y los años que cubren (`2001-2025`). En un país son las de su capital. Quien lo muestre tiene que citar a NASA POWER con `version` y `accessed_on` ([cumplimiento](../legal/cumplimiento.md) §1). Los listados no lo llevan.

`production_places` son los destinos de `attributes.countries` que están en Kudos y se pueden ver: `{country, id, category: {slug}}`, con `country` igual que en `attributes.countries`, o `[]`. Son los países de producción; dónde transcurre la historia es `set_in`, en `/relations`. Solo las películas tienen países: de las series no se guardan. Los listados no lo llevan.

`people` es la dirección, la creación y los 10 primeros del reparto, ya en orden: `{id, name, slug, role, character, photo}`. `id` es un UUID, el mismo en todos los títulos; `role` es `director`, `creator` o `cast`; `slug` es `null` si la persona no tiene ficha, y entonces no se enlaza. Solo va en este endpoint, no en los demás que usan el recurso. `attributes.directors` y `attributes.creators` siguen siendo listas de nombres.

```json
{
  "data": {
    "rating_avg": 84,
    "vote_count": 20,
    "rating_distribution": [
      { "min": 0, "max": 9, "count": 0 },
      …
      { "min": 90, "max": 100, "count": 9 }
    ]
  }
}
```

- Solo cuentan los votos `type = vote` con nota (los mismos que `vote_count`): la suma de `count` coincide con `vote_count`. Los `want` y `not_interested` no entran.
- Se calcula en cada petición con una sola consulta agrupada (`ItemStatsService::ratingDistribution()`); no hay caché que invalidar.

### `GET /api/items/{item}/relations`

Los ítems del catálogo relacionados con este según Wikidata, por grupos, con el formato de los listados. Cada grupo tiene como mucho `discovery.relations.limit` ítems, y va vacío si no hay ninguno.

| Grupo | Qué contiene |
|---|---|
| `set_in` | Los destinos donde está ambientado |
| `based_on` | Las obras en las que se basa |
| `adaptations` | Las obras que se basan en él |
| `saga` | Los demás ítems de sus sagas, por orden de estreno |
| `set_here` | Las obras ambientadas en él, si es un destino |

Los grupos que no son la saga van de más a menos valorado. Un ítem no se repite dentro de un grupo, pero puede salir en varios.

### `GET /api/people/{slug}`

Los datos de una persona, su atribución y su filmografía del catálogo (`filmography.director`, `.creator` y `.cast`), con el formato de los listados y del título más reciente al más antiguo.

- Da 404 si no tiene ficha: hacen falta dos títulos visibles, así que una ficha puede desaparecer si se oculta uno.
- `attribution.data_source` es siempre TMDB. `attribution.biography_source` lleva la licencia si el texto es de Wikipedia, y es `null` si no hay biografía.

## 8) Imágenes de los ítems

Las imágenes salen del catálogo o de una propuesta: `images` no se acepta al crear o editar un ítem ni al editar una propuesta.

Los listados (`GET /api/items`, la portada, las recomendaciones, los parecidos, el *onboarding*, las listas, los perfiles públicos, la comparación, la actividad y el chat) usan `ItemListResource`, que solo devuelve la primera imagen del ítem, con sus dos variantes:

```json
{
  "images": [
    {
      "variants": {
        "thumb": "items/…/…-thumb.webp",
        "banner": "items/…/…-banner.webp"
      },
      "meta": { "width": 2000, "height": 3000, "orientation": "portrait", "aspect_ratio": 0.6667, "color": "#3a2f28" },
      "alt": "…"
    }
  ]
}
```

- `thumb` mide como mucho 400 px de ancho y `banner`, 1280 px; ninguna amplía la original, cuyo ancho es `meta.width`. Con eso el frontend arma el `srcset` del póster de la ficha. Las tarjetas pintan solo `thumb` y usan `banner` para precargar el póster antes de abrir la ficha.
- Si la imagen no tiene alguna de las variantes, su clave va a `null`.

`GET /api/categories` da en `covers` los títulos que representan a cada categoría: hasta 5 (`discovery.covers`), los más populares que tienen imagen, del más al menos popular y con los campos de un título relacionado (`ItemMinimalResource`). Sin ninguno es `[]`. Las demás respuestas con una categoría no llevan `covers`.

## 9) Chat entre conexiones

`{partner}` es el id de la otra persona. Si no hay conexión con efecto con ella, todas las rutas dan el mismo `404` («La conversación no existe.»), sin decir el motivo.

Si la otra persona borró su cuenta, `{partner}` es el id de la conversación, que solo se puede leer, marcar como leída, reportar y borrar: enviar, pedir coincidencias y borrar un mensaje dan `404`. En `partner`, el `name` es «Cuenta borrada» y lo demás, `null`; **`partner.id` a `null` es lo que dice que es de solo lectura**. El id antiguo de esa persona da `404` en todas las rutas.

| Ruta | Qué hace |
|---|---|
| `GET /api/conversations` | Conversaciones con mensajes, de la más reciente a la más antigua: `id` (el de la conversación), `partner`, `last_message` y `unread_count`. Paginada con `page` |
| `GET /api/conversations/unread-count` | `data.unread_count`: mensajes sin leer entre todas |
| `GET /api/conversations/{partner}/messages` | Los 50 últimos, en orden. `before=<position>`: los anteriores. `after=<position>`: solo los posteriores, para el sondeo |
| `GET /api/conversations/{partner}/matches` | Hasta 3 títulos (`id` y `name`) a los que las dos personas han dado 80 o más, para proponer cómo empezar |
| `POST /api/conversations/{partner}/messages` | Envía `body` (texto, hasta 1000 caracteres) con un `client_id` (uuid). Con `item_id` recomienda un título, y `body` pasa a ser opcional |
| `POST /api/conversations/{partner}/read` | Marca como leídos los mensajes hasta `position`, incluido. Nunca retrocede |
| `DELETE /api/conversations/{partner}/messages/{message}` | Borra un mensaje propio, para las dos personas |
| `DELETE /api/conversations/{conversation}` | Borra del todo la conversación de quien borró su cuenta. Con cualquier otra, `404` |

```json
{
  "data": [
    { "id": "…", "position": 12, "client_id": "…", "is_mine": true, "body": "Hola", "created_at": "2026-12-22T12:00:00+00:00" }
  ],
  "meta": {
    "partner": { "id": "…", "name": "ana", "username": null, "avatar": null },
    "conversation_id": "…",
    "has_more": false
  }
}
```

- `client_id` solo sale en los mensajes propios. Al reintentar un envío se repite el mismo: si ya se había guardado, la respuesta es `200` con ese mensaje en lugar de `201`.
- `item` solo sale en los mensajes que recomiendan un título: es el ítem de los listados, con el `user_vote` de quien mira, o `null` si la ficha ya no está visible. Sin frase, `body` es `""`, también en `last_message`. Recomendar una ficha que no está visible da `422`.
- `position` crece dentro de la conversación y tiene huecos si se borran mensajes. Con `has_more` a `true` se pide la página siguiente desde el primero (`before`) o el último (`after`) recibido.
- `after=0` sirve para una conversación vacía. Con `after` no viene `meta.partner`.
- `meta.conversation_id` es `null` hasta el primer mensaje. Con él se vuelve a pedir la conversación tras un `404`: si responde, la otra persona ha borrado su cuenta.
- El sondeo no dice qué mensajes se han borrado: desaparecen al volver a cargar la conversación.
- Si dos personas rompen y vuelven a conectar, la conversación es otra y las posiciones empiezan de nuevo en 1: tras un `404` hay que cargarla desde el principio.
- `partner.username` es `null` si su perfil no es público; el nombre visible es `name`.
- Enviar tiene dos límites, por minuto y por día (`429`); cuentan también los reintentos.
- Un mensaje recibido se reporta con `POST /api/reports` y `reportable_type: "message"`, también con la conexión rota. En `GET /api/admin/reports`, su `content` lleva `messages`: el reportado y los de alrededor (`body`, `sent_at`, `sent_by`: `author` o `reporter`, `is_reported` y, si recomienda un título, `item_name`). `content` es `null` cuando la copia se borra por su plazo. La acción `hide` no vale para un mensaje (`422`).

## 10) Listado de ítems

### `GET /api/items`

Todos los parámetros son opcionales y se combinan entre sí. La lista completa, con sus límites, está en la documentación OpenAPI; aquí, lo que no se deduce de ella.

**Búsqueda** (`search`, igual en los votos propios y en la administración): por el título o el título original, sin distinguir tildes, mayúsculas ni signos.

- Los números del 0 al 20 valen en cifras o en letras, en español e inglés («doce» y «12»), y en romanos desde el II si no son la primera palabra («Rocky II», pero no «V de Vendetta»).
- Encuentra los títulos con todas las palabras, en cualquier orden, y los parecidos: con alguna palabra que falta o con erratas. Una palabra en común no basta: «toy story» no encuentra «Love Story».
- Erratas: una letra cambiada o que falta en palabras de seis letras o más («avater»). En las más cortas, en general no. Dos letras intercambiadas se toleran al final de la palabra («naruot») y, en las de once letras o más, en cualquier posición («intesrtellar»); en el interior de las más cortas, no («barcelnoa»). Con todas las palabras de menos de cuatro letras no se buscan parecidos.
- Sin `sort_by`, ordena por exactitud: título idéntico, empieza por el texto, contiene la frase, contiene todas las palabras y parecido. A igual exactitud, el más popular.

**Personas en la búsqueda** (solo en este listado; ni en los votos ni en la administración): si el texto es el nombre de alguien, salen también los títulos en los que participa.

- Hace falta una coincidencia clara: el nombre o el apellido completos («robert de niro», «de niro»), de alguien al menos tan popular como la película o serie más popular con esas mismas palabras. Los destinos y los videojuegos no cuentan, porque su popularidad está en otra escala. Un nombre de pila suelto no basta. Los nombres a medias o con erratas («rovert de niro») solo cuentan si no hay ningún título. Como mucho, 3 personas (`discovery.people_search`).
- `meta.people` (solo con `search`): las que tienen página, de la más exacta a la menos: `id` (el UUID), `name`, `slug`, `photo` (`thumb` y `large`, o `null`) y `roles` (`director`, `creator` o `cast`, primero el más frecuente). De quien no tiene página salen solo sus títulos.
- `searched_person` (`name`, `role`): por quién sale el ítem. No está en los que solo coinciden por el título.
- Los títulos de una persona van detrás de los que contienen todas las palabras y delante de los parecidos: primero aquellos en los que dirige, crea o es de los 5 primeros del reparto, y después por popularidad. Los filtros y `sort_by` valen también para ellos.

**Orden** (`sort_by`, con `sort_order=asc|desc`; por defecto, `vote_avg` y `desc`, o la exactitud si hay `search`):

| `sort_by` | Ordena por |
|---|---|
| `vote_avg` | La puntuación bayesiana, no la media que se muestra |
| `popularity` | La popularidad en la fuente del catálogo |
| `votes` | El número de votos con nota |
| `released` | La fecha de estreno. Los ítems sin fecha van al final en los dos sentidos |
| `recent` | La fecha de alta en Kudos |
| `name` | El nombre |
| `random` | Al azar. Con sesión, quita lo que ya tiene un voto propio |

**Filtros:**

| Parámetro | Qué deja |
|---|---|
| `unrated=1` | Los ítems sin ningún voto propio; `want` y `not_interested` también cuentan como voto. Sin sesión no filtra nada |
| `min_score=80` | Los que tienen esa nota o más, tal como la redondea la tarjeta (un 79,5 es un 80). Quita los que no tienen nota |
| `year_from`, `year_to` | Los estrenados entre esos años, incluidos. Quita los que no tienen fecha |
| `runtime_min`, `runtime_max` | Las películas que duran esos minutos, incluidos los extremos |
| `filters[genres]=Drama` | Los que tienen ese valor exacto en el atributo. Necesita `category_slug` o `category_id` |
| `filters[genres][]=Drama&filters[genres][]=Comedia` | Los que tienen alguno de los valores (hasta `discovery.filters.max_selected_values`). Con varios atributos se exigen todos |

- Los atributos de `filters` y sus valores salen de `GET /api/categories/{slug}/filters`. La duración y el año no están ahí: no son una lista de valores.
- Una serie terminada es `filters[status][]=Finalizada&filters[status][]=Cancelada`.
- Un filtro que no es de la categoría pedida (la duración en Series, el año en Destinos) o un rango al revés dan `422`.

## 11) ADN cultural

### `GET /api/profile/dna`

El ADN de quien tiene la sesión. El campo `dna` de `GET /api/users/{username}` lleva solo `rated`, `missing`, `categories`, `genres`, `decade`, `community` y `contrarian`; lo demás es solo para su dueño:

```json
{
  "archetype": { "key": "explorer", "name": "Radar de rarezas", "phrase": "Encuentras joyas donde casi nadie está mirando." },
  "least_liked_genres": [{ "name": "Terror", "titles": 4, "average": 35 }],
  "popularity": { "niche_percentage": 40, "titles": 25, "verdict": "niche" },
  "hidden_gem": { "item": {}, "rating": 95 },
  "by_category": [
    {
      "category": { "id": "uuid", "name": "Películas", "slug": "peliculas", "icon": null },
      "rated": 12,
      "missing": 0,
      "decade": { "year": 1990, "titles": 5, "average": 84.2 },
      "favorites": {
        "genres": [{ "name": "Drama", "titles": 6, "average": 88 }],
        "directors": [],
        "cast": []
      }
    }
  ]
}
```

- Con `missing` mayor que 0 en la raíz, todo lo general va vacío o a `null`. `by_category` no depende de eso: cada categoría tiene su propio `rated` y su propio `missing`, y salen todas las activas, también sin ningún título.
- Las claves de `favorites` dependen de la categoría y van siempre, aunque estén vacías: `genres`, `directors` y `cast` en Películas; `genres`, `creators` y `cast` en Series; `genres`, `platforms` y `studios` en Videojuegos; `countries` y `regions` en Destinos, cuya `decade` es siempre `null`.
- `popularity.titles` son los títulos con popularidad conocida, no todos los valorados. `verdict` es `mainstream`, `balanced` o `niche`.
- `popularity` y `hidden_gem` pueden ser `null` aunque haya ADN. `archetype`, no.

## 12) Estadísticas

### `GET /api/profile/statistics`

Las de quien tiene la sesión; ninguna otra respuesta las lleva. Además de los totales (`total_votes`, `average_rating`…):

```json
{
  "ratings": { "titles": 12, "average": 71.5, "distribution": [{ "min": 0, "max": 9, "count": 1 }] },
  "by_category": [
    {
      "category": { "id": "uuid", "name": "Películas", "slug": "peliculas", "icon": null },
      "ratings": { "titles": 8, "average": 74.1, "distribution": [] },
      "top_100": { "rated": 5, "total": 100 }
    }
  ],
  "monthly_activity": [{ "month": "2026-01", "rated": 3, "imported": 0 }],
  "time_spent": {
    "movies": { "hours": 14.5, "titles": 8, "without_data": 1 },
    "series": { "episodes": 120, "titles": 4, "without_data": 0 }
  },
  "records": {
    "oldest": { "item": {}, "rating": 80 },
    "longest_movie": { "item": {}, "rating": 90, "minutes": 201 },
    "contrarian": { "item": {}, "rating": 20 },
    "busiest_month": { "month": "2026-01", "titles": 3 }
  }
}
```

- `distribution` tiene siempre diez tramos, como la de la ficha; `monthly_activity`, siempre 12 meses, del más antiguo al actual; y `by_category`, todas las categorías activas. Lo que no tiene votos va a 0, y su `average`, a `null`.
- `top_100.total` baja de 100 si la categoría tiene menos títulos con votos.
- `without_data` son los títulos sin duración o sin número de episodios, que no suman en `hours` ni en `episodes`.
- Cada récord es `null` si no hay datos.
- Los totales de la raíz cuentan también los títulos retirados; lo de arriba, solo los que se pueden ver. Por eso `ratings.titles` puede ser menor que `total_votes`.

## 13) Avisos *push*

| Ruta | Qué hace |
|---|---|
| `GET /api/push` | `data.public_key`: la clave con la que se suscribe el navegador. `null` si el servidor no tiene claves; entonces no se ofrecen |
| `POST /api/push/subscriptions` | Da de alta el navegador con lo que devuelve `PushSubscription.toJSON()`: `endpoint` y `keys` (`p256dh` y `auth`). Se puede repetir. `404` si el servidor no tiene claves |
| `DELETE /api/push/subscriptions` | Da de baja el `endpoint` del cuerpo. Responde lo mismo si no estaba |

- El alta enciende las preferencias `push_connections`, `push_messages` y `push_releases` que la persona no haya elegido y pone `push_offer_dismissed` a `true`: después hay que volver a pedir el perfil.
- Con más de 10 dispositivos se borra el más antiguo.
- `POST /api/logout` admite `push_endpoint`, el de ese navegador, para que deje de recibir avisos. `POST /api/logout-all` da de baja todos.
- Una sesión que caduca no da de baja el dispositivo: tiene que anular la suscripción el navegador (`unsubscribe()`), y el servidor la borra en el siguiente envío.

El *service worker* recibe este JSON:

```json
{ "kind": "message", "title": "Mensaje nuevo", "message": "ana te ha escrito.", "url": "/mensajes/<id>" }
```

`kind` es `connected`, `message` o `wishlist_released`. `url` es siempre una ruta de la web o `null`; la de los mensajes es la misma en toda la conversación, así que sirve de `tag` para agruparlos.

## 14) Curiosidades del ranking

| Ruta | Qué da |
|---|---|
| `GET /api/users/ranking/curiosities` | Quién destaca en cada cosa entre las personas con perfil público |
| `GET /api/categories/{category}/ranking/curiosities` | Qué título de la categoría destaca en cada cosa. `404` si está inactiva |

Son públicas y `data` es una lista, ya en el orden en el que se enseña. **La que no tiene datos suficientes no viene**, así que puede estar vacía. Los textos los pone el frontend según `key`; si no conoce una clave, la ignora.

```json
{ "key": "most_ratings_in_category", "value": 214, "unit": "ratings",
  "category": { "id": "…", "name": "Series", "slug": "series", "icon": "tv" },
  "user": { "id": "…", "name": "ana", "username": "ana", "avatar": null } }

{ "key": "best_rated_this_month", "value": 91.4, "unit": "average",
  "category": { "id": "…", "name": "Películas", "slug": "peliculas", "icon": "clapperboard" },
  "item": { "id": "…", "name": "Alien", "images": [], "rating_avg": 88.2, "vote_count": 120 } }
```

De los usuarios (`category` es `null` salvo en la primera, que viene una vez por categoría):

| `key` | `unit` | Quién es |
|---|---|---|
| `most_ratings_in_category` | `ratings` | Quien más títulos ha valorado de la categoría |
| `most_ratings_this_month` | `ratings` | Quien más ha valorado este mes |
| `highest_average`, `lowest_average` | `average` | Quien pone las notas más altas y más bajas |
| `most_reviews` | `reviews` | Quien más reseñas ha escrito |
| `most_list_likes` | `likes` | Quien suma más «me gusta» en sus listas públicas |
| `most_accepted_proposals` | `proposals` | Quien más propuestas aceptadas tiene |
| `longest_streak` | `days` | La racha de días seguidos más larga, aunque ya haya terminado |

De una categoría:

| `key` | `unit` | Qué título es |
|---|---|---|
| `most_votes` | `ratings` | El que más votos tiene |
| `most_votes_today` | `ratings` | El más votado hoy |
| `best_rated_this_month`, `worst_rated_this_month` | `average` | El mejor y el peor valorado con los votos de este mes, no con los de siempre (`item.rating_avg`) |
| `in_most_lists` | `lists` | El que está en más listas públicas |
| `most_divisive` | `deviation` | El de notas más dispares: desviación típica, de 0 a 50 |
| `most_commented` | `comments` | El que más comentarios tiene, con reseñas y respuestas |

- `average` y `deviation` van con un decimal, en la escala de 0 a 100; el resto son enteros.
- `user.username` es para enlazar el perfil y viene siempre. Si hay un bloqueo entre esa persona y quien mira, la curiosidad no viene, igual que sin datos suficientes.
- Quién cuenta, los mínimos y los desempates: [dominios.md](dominios.md#curiosidades-del-ranking).

## 15) Listas que me gustan

### `GET /api/profile/lists/liked`

Las listas a las que ha dado «me gusta» quien pregunta, de la más reciente a la más antigua y paginadas (`?page=`, `kudos.lists.liked_per_page` por página). Cada una lleva su autor, sus portadas, `items_count` y `likes_count`.

- Incluye las editoriales, que van sin autor.
- No salen las que ya no puede abrir: las privadas, las borradas y las de alguien con quien hay un bloqueo, en cualquiera de los dos sentidos. Tampoco cuentan en `meta.total`.
- Una lista no listada sí sale: quien le dio «me gusta» ya tenía su enlace.

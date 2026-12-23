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

- Crea una interacción. `type` es `vote`, `want` o `not_interested`; el valor heredado `skip` se acepta y se guarda como `not_interested`.
- La nota es obligatoria con `vote` y está prohibida con `want` y `not_interested`. Va en `rating` (entero de 0 a 100) o en `score` (la escala anterior: de 0 a 10, en pasos de 0,5). Si llegan las dos, vale `rating`; si no llega ninguna, el error va en `details.score`.
- Un `rating` de 0 es una nota válida. Sin nota, `rating` y `score` son `null`.
- Toda respuesta con `score` lleva al lado `rating`.
- Es idempotente por (`user_id`, `item_id`):
  - si la interacción ya existe, responde `200` sin mutar.
  - si se crea nueva, responde `201`.
- Un ítem borrado (*soft delete*) responde `422` `validation_error` con `details.item_id` ("El ítem no existe o ya no está disponible."), aunque ya hubiera una interacción. Un ítem inactivo responde `403` `forbidden`, y uno de una categoría inactiva, `404` `not_found`.

`meta` trae `total_kudos`, `kudos_awarded`, `vote_type`, `was_existing`, `idempotent_hit` y `reason` (`already_voted`, `already_wanted` o `already_skipped`, este último para `not_interested` y `skip`; `null` si se crea).

Ejemplo `200` idempotente (con `skip` heredado):

```json
{
  "message": "La interacción ya estaba registrada para este item.",
  "data": {
    "id": "...",
    "item_id": "...",
    "type": "not_interested",
    "score": null,
    "rating": null
  },
  "meta": {
    "total_kudos": 0,
    "kudos_awarded": 0,
    "vote_type": "not_interested",
    "was_existing": true,
    "idempotent_hit": true,
    "reason": "already_skipped"
  }
}
```

### `PUT /api/votes/{vote}`

- `type` es opcional: si falta, se mantiene el tipo actual (`vote`, `want` o `not_interested`; `skip` se acepta y se guarda como `not_interested`, también en los votos heredados).
- De `vote` a `vote`: cambia la nota (`rating` o `score`, opcional; si no llega, se conserva) y recalcula la media, sin kudos.
- De `want`, `not_interested` o `skip` a `vote`: hace falta `type: "vote"` y la nota (`rating` o `score`, obligatoria); la guarda y puede dar kudos. Enviar solo la nota sobre un `want` responde `422`.
- Entre `want` y `not_interested` no hay nota ni efectos (la nota está prohibida).
- De `vote` a otro tipo se rechaza con `422`: hay que borrar el voto y crearlo de nuevo.
- Si el ítem está borrado o inactivo, responde `422` con `details.vote`.
- `meta`: `kudos_awarded`, `total_kudos` y `vote_type`.

### `GET /api/votes/my-votes`

- Requiere autenticación.
- Lista las interacciones del usuario autenticado con paginación.
- Filtros soportados: `type` (`vote`, `want`, `not_interested` o `skip`), `category_slug`, `search` y `per_page` (de 1 a 100, 15 por defecto).
- Orden: `created_at` descendente y, en empate, `id` descendente.

Respuesta `200`:

```json
{
  "data": [
    {
      "id": "...",
      "type": "vote",
      "score": 8,
      "rating": 80,
      "item_id": "...",
      "voted_at": "2026-03-17T12:00:00Z",
      "item": {
        "id": "...",
        "name": "..."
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
- Excluye los ítems con los que el usuario ya ha interactuado (cualquier tipo: `vote`, `want`, `not_interested` o `skip`).
- Usa una cola aleatoria cacheada por usuario y categoría para mantener rotación estable.
- Si no quedan candidatos, responde `204`.
- `meta.remaining` es lo que queda del lote cacheado tras servir este ítem (máximo 49), no lo que le queda al usuario.
- `meta.remaining_total` es el total real que le queda por votar en la categoría, **incluido el ítem servido** (activos, descubribles, sin borrar y sin voto ni `skip` suyo). No se cachea: se cuenta en cada petición.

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

## 6) Grupos de rutas

`routes/api.php` agrupa las rutas por el acceso que exigen, con un archivo de `routes/api/` para cada grupo:

- **Públicas** (`public.php`, `auth.optional`): con token, los recursos conocen al usuario; sin él, es un invitado. Por ejemplo, `categories`, `items` y `home`.
- **Autenticadas** (`user.php`; `auth:sanctum`, `not_banned`): requieren sesión y que el usuario no esté baneado. Por ejemplo, `votes`, `imports`, `profile` y `catalog`.
- **Administración** (`admin.php`, las anteriores más `admin`): por ejemplo, `admin/items`, `admin/users` y `admin/reports`.

`routes/api/auth.php` reúne el registro, el inicio y cierre de sesión y la recuperación de la cuenta con su código.

## 7) Cambios respecto a la API anterior

- El 404 de un modelo que no existe pasa de `route_not_found` a `not_found`.
- 429, 405 y 500 responden con el formato `{"error"}`.
- Se han quitado `POST /api/forgot-password`, `POST /api/reset-password`, `GET /api/verify-email/{id}/{hash}` y `POST /api/email/verification-notification`.
- La administración de usuarios ya no devuelve `is_verified` ni `email_verified_at`, ni filtra por `is_verified`.
- Se ha quitado `GET /api/items/my-items`.
- Se ha quitado `GET /api/admin/proposals/pending`: usa `GET /api/admin/proposals?status=pending`.
- Los ítems ya no devuelven `can_vote`, `can_edit` ni `can_delete`, y los comentarios, `can_edit` ni `can_delete`.
- `images` ya no se acepta en las peticiones de escritura de ítems (creación, edición de administración) ni en la edición de propuestas.
- `POST /api/proposals` puede traer `meta.images_failed: true` si no se pudieron procesar las imágenes.
- La ficha de un ítem añade `vote_distribution` y `rating_distribution` (ver §8).
- Las notas y las medias llevan al lado su valor de 0 a 100: `rating` junto a `score`, `rating_avg` junto a `vote_avg` y `average_rating` junto a `average_score`.
- Los listados de ítems añaden `images[].variants.banner` (ver §9).

## 8) Ficha de un ítem

### `GET /api/items/{item}`

El mismo recurso (`ItemDetailResource`) lo usan también `GET /api/categories/{category}/next-item`, la creación de un ítem, las respuestas de administración de ítems y las del catálogo, así que los dos repartos van en todas.

Con sesión, `can_recommend` dice si se puede recomendar por el chat: la ficha está activa y hay al menos una conexión con efecto.

`rating_avg` es la media de 0 a 100 con un decimal, o `null` si el ítem no tiene votos.

`rating_distribution` es el reparto de los votos con nota en diez tramos de la escala de 0 a 100: entradas `{min, max, count}` en orden ascendente (0–9, 10–19 … 90–100), con los tramos sin votos a 0.

`vote_distribution` es el reparto de los votos con nota por nivel de la escala anterior: una lista de 5 entradas `{score, count}` en orden ascendente (de 2 a 10), con los niveles sin votos a 0.

```json
{
  "data": {
    "vote_avg": 8.4,
    "rating_avg": 84,
    "vote_count": 20,
    "vote_distribution": [
      { "score": 2, "count": 1 },
      { "score": 4, "count": 2 },
      { "score": 6, "count": 3 },
      { "score": 8, "count": 5 },
      { "score": 10, "count": 9 }
    ],
    "rating_distribution": [
      { "min": 0, "max": 9, "count": 0 },
      …
      { "min": 90, "max": 100, "count": 9 }
    ]
  }
}
```

- Solo cuentan los votos `type = vote` con nota (los mismos que `vote_count`): la suma de `count` de cada reparto coincide con `vote_count`. Los `want`, `not_interested` y `skip` no entran.
- En `vote_distribution`, cada nota va al nivel más cercano y, si queda en medio, al de arriba: 0–2,9 → 2, 3–4,9 → 4, 5–6,9 → 6, 7–8,9 → 8 y 9–10 → 10.
- Se calcula en cada petición con una sola consulta agrupada (`ItemStatsService::distributions()`); no hay caché que invalidar.

## 9) Imágenes en los listados de ítems

Los listados (`GET /api/items`, la portada, las recomendaciones, el *onboarding*, las listas y los perfiles públicos) usan `ItemListResource`, que solo devuelve la primera imagen del ítem, con sus dos variantes:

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

## 10) Chat entre conexiones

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

# Base de datos

PostgreSQL 18. Clave primaria UUID en todas las tablas. La extensión `pg_trgm` se crea en `0001_01_01_000000_create_users_table.php`.

## 1. Principios

1. **La base de datos propia es la fuente de lectura.** Las APIs externas solo se llaman para importar, refrescar o buscar bajo demanda; nunca al servir una página.
2. **Esquema contenido:** antes que una tabla nueva, se amplía una existente cuando basta (por ejemplo, `votes.type` en lugar de una tabla `user_items`). El §4 recoge lo descartado.
3. **Migraciones nuevas** con un `down()` que funcione (R5).
4. **Datos externos:** se guarda la ficha normalizada (textos en español, atributos, fechas, IDs externos e imágenes reducidas con su licencia). **Nunca** se guarda el payload en bruto (TMDB prohíbe conservarlo más de 6 meses). Lo volátil va solo en Redis, con TTL.

## 2. Esquema actual

| Tabla | Columnas relevantes |
|---|---|
| `users` | `name` (no único, sin uso visible), `email` (único, nullable), `email_verified_at`, `total_kudos`, `creations_accepted`, rachas, `is_banned`, `banned_until`, `ban_reason`, `banned_by`, `username` (string(30), único, nullable), `comparison_code` (único, nullable), `affinity_signature` (char(32), nullable) |
| `profiles` | 1:1 con `users`: `avatar`, `biography`, `social_links` (jsonb), `city`, `birthdate`, `interests` (jsonb, default `'[]'`: slugs de categoría elegidos en el onboarding), `is_public`, `show_dna`, `soulmates_enabled`, `wishlist_matches_enabled` y `ratings_visible_to_connections` (bool, default `false`), `age_group_changed_at` (nullable), `last_age_group` (string(10), nullable) |
| `user_blocks` | `blocker_id` y `blocked_id` (FK a `users`, cascade), `created_at`. PK `(blocker_id, blocked_id)` e índice `(blocked_id)` |
| `follows` | `follower_id` y `followed_id` (FK a `users`, cascade), `created_at`. PK `(follower_id, followed_id)` e índice `(followed_id)` |
| `user_affinities` | `user_id` y `affine_user_id` (FK a `users`, cascade), `percentage` (smallint), `common` (títulos valorados por los dos), `calculated_at`. PK `(user_id, affine_user_id)` e índice `(affine_user_id)` |
| `soulmate_dismissals` | `user_id` y `dismissed_user_id` (FK a `users`, cascade), `created_at`. PK `(user_id, dismissed_user_id)` e índice `(dismissed_user_id)` |
| `connection_interests` | `user_id` y `target_id` (FK a `users`, cascade), `created_at`. PK `(user_id, target_id)` e índice `(target_id)` |
| `connections` | `user_a_id` y `user_b_id` (FK a `users`, cascade), `created_at`. PK `(user_a_id, user_b_id)`, índice `(user_b_id)` y CHECK `user_a_id < user_b_id` |
| `connection_breaks` | `user_id` (quien rompe) y `target_id` (FK a `users`, cascade), `created_at`. PK `(user_id, target_id)` e índice `(target_id)` |
| `conversations` | `user_a_id` y `user_b_id` (nullable, FK a `users`, cascade), `last_position`, `user_a_read_position` y `user_b_read_position` (integer, default 0), `created_at`, `closed_at` (nullable). Índices `(user_a_id)` y `(user_b_id)`, único parcial `conversations_open_unique` sobre `(user_a_id, user_b_id) WHERE closed_at IS NULL` y CHECK `user_a_id < user_b_id` |
| `messages` | `conversation_id` (FK, cascade), `sender_id` (nullable, FK a `users`, cascade), `client_id` (uuid), `position`, `body` (string(1000)), `item_id` (nullable, FK a `items`, cascade: el título que recomienda), `created_at`. Únicos `(conversation_id, position)` y `(sender_id, conversation_id, client_id)` |
| `categories` | `name` (único), `description` (NOT NULL), `slug` (único, clave de ruta), `image`, `attribute_schema` (jsonb, default `'[]'`), `is_active` (default true), `sort_order` (smallInteger, default 0), `icon` (string(32), nullable) |
| `items` | `name`, `description` (text, **nullable**), `images` (jsonb), `status` (`active`/`inactive`), `vote_avg` (float), `vote_count`, `bayes_score` (float, default 0), `quality_score` (smallInteger, default 0), `creator_id` (nullable), `category_id`, borrado suave, `slug` (único, nullable), `original_title`, `released_at` (date), `attributes` (jsonb, default `'{}'`), `popularity` (float, default 0), `wikidata_id` (string(16), único, nullable), `description_source`, `description_url` y `last_synced_at` (timestampTz). Índices: `(status, vote_avg, vote_count)`, parcial `items_live_category_id_status_index(category_id, status) WHERE deleted_at IS NULL` (recuentos de ítems por categoría con *index only scan*), `(category_id, status, bayes_score)`, `(category_id, status, quality_score)`, `(category_id, status, released_at)`, `(category_id, status, popularity)` (populares por categoría), `(category_id, status, created_at)` (orden `recent` del listado), `(creator_id)`, únicos `items_slug_unique` e `items_wikidata_id_unique`, y GIN: trigram `items_name_trgm_idx(name)`, trigram `items_original_title_trgm_idx(original_title)` y `items_attributes_gin_idx(attributes)` |
| `item_sources` | `item_id` (FK, cascade), `provider`, `external_id`, `url`, `is_primary`, `last_synced_at`, timestamps. Único `(provider, external_id)` e índice `(item_id)` |
| `lists` | `user_id` (FK, cascade), `title` string(120), `slug` (único), `description` (nullable), `visibility` (`public`/`unlisted`/`private`, default `private`), `is_ranked` (default false), `is_editorial` (default false), `cover_item_id` (FK nullable, `nullOnDelete`), `items_count` y `likes_count` (default 0), `hidden_by_moderation_at` y `published_at` (timestamp nullable), timestamps, borrado suave. Índices `(user_id)` e `(is_editorial, visibility)` |
| `list_likes` | `user_id` (FK, cascade), `list_id` (FK, cascade), `created_at`. PK `(user_id, list_id)` e índice `(list_id)` |
| `list_items` | `list_id` (FK, cascade), `item_id` (FK, cascade), `position`, `note` string(280) nullable, timestamps. Único `(list_id, item_id)`; índices `(list_id, position)` e `(item_id)` |
| `notifications` | `id` (uuid, PK), `type`, `notifiable_type` + `notifiable_id` (uuid; índice `(notifiable_type, notifiable_id)`), `data` (text con JSON), `read_at` (nullable), timestamps. Tabla estándar de Laravel con `uuidMorphs` |
| `votes` | `type` (`vote`/`want`/`not_interested`, y `skip` heredado; CHECK `votes_type_check`), `rating` smallint nullable (0–100, CHECK `votes_rating_check`), `score` decimal(4,1) nullable (la nota anterior, 0–10), `imported_at` (nullable: llegó en una importación), `user_id`, `item_id`. Único `votes_user_item_unique(user_id, item_id)`; índices `(item_id, type)` y `(user_id, type)` |
| `vote_imports` | `user_id` (FK, cascade), `source` (`imdb`/`letterboxd`/`generic`/`tmdb`), `status`, `scale` (5, 10 o 100), `max_rating` (la nota más alta del archivo), `created_items`, `summary` (jsonb), `finished_at`, timestamps. Índice `(user_id, created_at)` y parcial único `vote_imports_active_unique(user_id)`: una en curso por usuario |
| `vote_import_rows` | `id` (bigint), `vote_import_id` (FK, cascade), `position` (la fila del archivo), `title`, `year`, `category`, `imdb_id`, `rating` (en la escala del archivo; nullable: sin nota es un título pendiente, para la *wishlist*), `status`, `item_id` (FK nullable, `nullOnDelete`), `external_id`, `candidates` (jsonb, solo si hubo dudas). Único `(vote_import_id, position)`; índices `(vote_import_id, status, position)` e `(item_id)`. Temporal: se borra al cerrar la importación |
| `comparison_uses` | `day` (date, PK), `uses`: comparaciones vistas ese día con un enlace. Sin ids de nadie, así que no entra en la exportación ni en el borrado de la cuenta |
| `item_comments` | `user_id` nullable (comentario anonimizado), `content`, `is_hidden`, `hidden_reason`, `hidden_by`, borrado suave, `parent_id` (FK a la propia tabla, `cascadeOnDelete`; índice `(parent_id, created_at)`) y `vote_id` (FK a `votes`, `nullOnDelete`; índice `(vote_id)`; índice parcial único `item_comments_review_unique`) |
| `proposals` | La misma forma que `items` + `status`, `reviewed_by`, `admin_notes` |
| `kudos_transactions` | `kudos_amount`, `reason`, `action_key` (único), referencia polimórfica. Índice `(user_id)` |
| Otras | spatie (roles y permisos), `personal_access_tokens` (vacía: el login ya no emite tokens, [ADR 0007](../adr/0007-cookie-sanctum.md)), `cache`, `jobs`, `failed_jobs` |

## 3. Detalle por tabla

Lo que la tabla del §2 no cuenta: tipos, formatos y reglas de las columnas con más lógica.

### Ítems

| Columna | Tipo | Notas |
|---|---|---|
| `description` | text, nullable | "Sin descripción" es válido, pero la ficha nunca llega al umbral de la cola y los destacados (tope de `ItemQualityScorer`), y nunca se rellena con plantillas |
| `bayes_score` | float, default 0 | Media bayesiana; la calcula `ItemStatsService` ([../adr/0001-ranking-bayesiano.md](../adr/0001-ranking-bayesiano.md)). Índice `(category_id, status, bayes_score)` |
| `quality_score` | smallInteger, default 0 | 0–100; sin descripción, como máximo `min_quality_for_discovery` − 1; la calcula `ItemQualityScorer` ([../adr/0002-quality-score.md](../adr/0002-quality-score.md)). Índice `(category_id, status, quality_score)` |
| `slug` | string, nullable, único | `{nombre-en-slug}-{año}` con sufijo si colisiona. Nullable para los ítems de propuestas antiguas |
| `original_title` | string, nullable | `name` = título en español; `original_title` = título original. Índice GIN trigram `items_original_title_trgm_idx` |
| `released_at` | date, nullable | Base de "Novedades" y de los avisos de la *wishlist*. Índice `(category_id, status, released_at)` |
| `attributes` | jsonb, default `'{}'`, índice GIN | Según `categories.attribute_schema` |
| `popularity` | float, default 0 | Popularidad **externa** (TMDB `popularity`, IGDB `max(hypes, total_rating_count)`). Índice `(category_id, status, popularity)` |
| `wikidata_id` | string(16), nullable, único | QID. El importador solo cruza por él dentro de la misma categoría |
| `description_source` | string(32), nullable | `tmdb`, `steam`, `wikipedia_es`, `wikidata` o `manual` (IGDB solo tiene sinopsis en inglés y nunca se guarda) |
| `description_url` | string, nullable | Obligatoria si el texto viene de Wikipedia (CC BY-SA) |
| `last_synced_at` | timestampTz, nullable | Última sincronización con el proveedor principal |

**`items.images`** (jsonb, array): cada entrada guarda `disk`, `alt`, `order`, las rutas de sus variantes (`variants.thumb` y `variants.banner`), `meta` (las dimensiones de la imagen original y su color dominante), `role` (`poster`/`banner`), `license` (`"© titular de derechos"`, `"CC BY-SA 4.0"`, `"Dominio público"`…), `author` (nullable) y `source_url`.

### Fuentes externas (`item_sources`)

| Columna | Tipo | Notas |
|---|---|---|
| `id` | uuid PK | |
| `item_id` | uuid FK → `items`, `cascadeOnDelete` | |
| `provider` | string(32) | `tmdb`, `igdb`, `steam` (secundaria, solo para la descripción), `wikidata` (secundaria, o **principal** en destinos) o `wikipedia_es` |
| `external_id` | string(64) | TMDB: `movie:603` / `tv:1399` (sus IDs se solapan) |
| `url` | string, nullable | Ficha pública en la fuente |
| `is_primary` | boolean, default false | El proveedor que manda; uno por ítem |
| `last_synced_at` | timestampTz, nullable | |
| timestamps | | |

Índices: único `(provider, external_id)` e `(item_id)`.

### Categorías

| Columna | Tipo | Notas |
|---|---|---|
| `attribute_schema` | jsonb, default `'[]'` | Formato más abajo |
| `is_active` | boolean, default true | Las inactivas no salen en la portada ni en la API pública |
| `sort_order` | smallInteger, default 0 | |
| `icon` | string(32), nullable | Icono lucide (`clapperboard`, `gamepad-2`, `map-pin`) para los *placeholders* |

**Formato de `attribute_schema`.** Tipos posibles: `string`, `integer`, `minutes`, `date`, `tags` (array de strings), `coordinates` (`{lat, lng}`) y `url`.

```json
[
  { "key": "year",      "label": "Año",       "type": "integer", "filterable": true,  "show_in_card": true },
  { "key": "genres",    "label": "Géneros",   "type": "tags",    "filterable": true,  "show_in_card": true },
  { "key": "runtime",   "label": "Duración",  "type": "minutes", "filterable": false, "show_in_card": false },
  { "key": "directors", "label": "Dirección", "type": "tags",    "filterable": false, "show_in_card": false }
]
```

`CategorySeeder` siembra el esquema de cada categoría desde la constante `ATTRIBUTE_SCHEMA` de su proveedor (`TmdbMovieProvider`, `TmdbTvProvider`, `IgdbGameProvider` y `WikidataPlaceProvider`).

`peliculas`:

| key | label | type | filterable | show_in_card |
|---|---|---|---|---|
| `year` | Año | `integer` | sí | sí |
| `genres` | Géneros | `tags` | sí | sí |
| `runtime` | Duración | `minutes` | no | no |
| `directors` | Dirección | `tags` | no | no |
| `countries` | Países | `tags` | no | no |
| `original_language` | Idioma original | `string` | no | no |

`series`:

| key | label | type | filterable | show_in_card |
|---|---|---|---|---|
| `year` | Año | `integer` | sí | sí |
| `genres` | Géneros | `tags` | sí | sí |
| `seasons` | Temporadas | `integer` | no | no |
| `episodes` | Episodios | `integer` | no | no |
| `creators` | Creación | `tags` | no | no |
| `networks` | Cadenas | `tags` | no | no |
| `status` | Estado | `string` | no | no |

`videojuegos`:

| key | label | type | filterable | show_in_card |
|---|---|---|---|---|
| `year` | Año | `integer` | sí | sí |
| `genres` | Géneros | `tags` | sí | sí |
| `platforms` | Plataformas | `tags` | sí | no |
| `developers` | Desarrollo | `tags` | no | no |

La migración de datos `activate_videojuegos_category` (`2026_11_04_000000`) activa `videojuegos` y le pone ese esquema en las bases sembradas antes de que la categoría existiera (el panel de administración no permite activarla). Si la categoría no existe no hace nada, y su `down()` la devuelve a inactiva y con `attribute_schema = []`.

### Votos

`votes.type` está limitado por la restricción `votes_type_check`:

```sql
CHECK (type IN ('vote', 'skip', 'want', 'not_interested'))
```

- `vote` = lo conozco y lo valoro (nota obligatoria);
- `want` = me interesa (*wishlist*);
- `not_interested` = no me interesa;
- `skip` = valor heredado que la API normaliza a `not_interested`.

El `down()` de `extend_votes_type_check` convierte `want` y `not_interested` en `skip` antes de restaurar la restricción original. Por qué hay tipos de voto y no una tabla de *wishlist*: [../adr/0005-votacion-dos-pasos-wishlist.md](../adr/0005-votacion-dos-pasos-wishlist.md).

La nota se guarda en `rating` (0–100) y en `score` (0–10). Un 0 es una nota; sin nota, las dos son `null`. Al escribir una con el modelo se escribe la otra; con SQL directo hay que escribir las dos. Los cálculos leen `score`, porque la imagen anterior no actualiza `rating`: [../adr/0008-escala-0-100.md](../adr/0008-escala-0-100.md).

`vote_imports.summary` empieza con lo que se sabe al leer el archivo o las listas de TMDB (`total`, `episodes`, `invalid`) y, al cerrarse la importación, añade las filas de cada estado. Mientras está en curso, ese recuento sale de `vote_import_rows`. El flujo: [arquitectura.md](arquitectura.md) §2.

### Listas

| Tabla | Columnas |
|---|---|
| `lists` | `id` uuid, `user_id` FK (cascade), `title` string(120), `slug` único, `description` text nullable, `visibility` (`public`/`unlisted`/`private`, default `private`), `is_ranked` bool default false, `is_editorial` bool default false, `cover_item_id` FK nullable (`nullOnDelete`), `items_count` int default 0, `likes_count` int default 0, `hidden_by_moderation_at` timestamp nullable (la moderación ocultó la lista y el dueño no puede volver a publicarla), `published_at` timestamp nullable (primera vez que se hizo pública, o null si nunca lo ha sido; las que ya lo eran al crear la columna llevan su `created_at`), timestamps, borrado suave. Índices `(user_id)` e `(is_editorial, visibility)` |
| `list_items` | `id` uuid, `list_id` FK (cascade), `item_id` FK (cascade), `position` int, `note` string(280) nullable, timestamps. Único `(list_id, item_id)`; índices `(list_id, position)` e `(item_id)` |
| `list_likes` | `user_id` FK (cascade), `list_id` FK (cascade), `created_at`. PK `(user_id, list_id)`; índice `(list_id)` |

### Comunidad

- `item_comments.parent_id`: uuid nullable, FK a la propia tabla (`cascadeOnDelete`). Un solo nivel de respuestas, validado en el Form Request.
- `item_comments.vote_id`: uuid nullable, FK a `votes` (`nullOnDelete`). Si tiene valor, el comentario es una reseña. Máximo una por usuario e ítem: validado en el Form Request y garantizado por el índice parcial único `item_comments_review_unique` sobre `(item_id, user_id) WHERE vote_id IS NOT NULL AND deleted_at IS NULL`.
- `item_comments.user_id` nullable: un comentario con `user_id` nulo es un comentario anonimizado al borrar la cuenta de su autor (texto `[comentario eliminado]`). La FK `item_comments_user_id_foreign` (`cascadeOnDelete`) se conserva. El `down()` de su migración borra los comentarios anonimizados (y sus respuestas, por la FK `parent_id`) antes de volver a `NOT NULL`.
- `reports`:
  - `id` uuid, `reporter_id` FK nullable (`nullOnDelete`);
  - `reportable_type` (string, FQCN: `App\Models\ItemComment`, `UserList`, `User` o `Message`, sin *morph map*), `reportable_id` (uuid), con `uuidMorphs('reportable')`;
  - `reason`: `spam`/`odio`/`acoso`/`ilegal`/`spoiler`/`otro`; `details` text nullable;
  - `status`: `pending`/`resolved`/`dismissed`, default `pending`;
  - `resolved_by` FK nullable, `resolution_note` text nullable, `resolved_at` nullable, timestamps;
  - `message_copy` (jsonb) y `message_author_id` (FK a `users`, `nullOnDelete`), solo en los reportes de mensajes: la copia que ve la administración y su autor. Las dos pasan a `null` a los 12 meses;
  - índices `(status, created_at)` y `(reportable_type, reportable_id)`;
  - índice parcial único `reports_pending_unique` sobre `(reporter_id, reportable_type, reportable_id) WHERE status = 'pending'` (un usuario no repite un reporte pendiente del mismo contenido).
- `notifications`: la tabla estándar de Laravel con `uuidMorphs('notifiable')` en lugar de `morphs` (los usuarios son UUID; con `morphs` el `notifiable_id` sería bigint y el INSERT fallaría).

### Usuarios y perfiles

- `users.email`: nullable, porque es un dato opcional del perfil. El `down()` de esa migración pone `<id>@sin-correo.invalid` a las cuentas sin correo.
- `users.username`: string(30), único y nullable, aunque todas las cuentas lo tienen: es nullable solo mientras la versión anterior de la API pueda crear cuentas sin él.
- `users.privacy_accepted_at`: timestampTz, nullable; se rellena en el registro.
- `users.comparison_code`: código del enlace para comparar gustos; `null` si no hay ninguno. Es una columna y no una tabla porque cada cuenta tiene como mucho un enlace, y así se borra con ella.
- `profiles.interests`: jsonb, default `'[]'`, con los slugs de categoría elegidos en el onboarding.
- `profiles.is_public`: bool, default **false** (privacidad por defecto, [../legal/cumplimiento.md](../legal/cumplimiento.md) §4).
- `profiles.show_dna`: bool, default **false**, por el mismo motivo. Enseña el ADN cultural en el perfil público; con el perfil privado no tiene efecto.
- `profiles.soulmates_enabled`: bool, default **false**, por el mismo motivo. Solo puede ser `true` con fecha de nacimiento.
- `profiles.wishlist_matches_enabled`: bool, default **false**, por el mismo motivo. Solo tiene efecto con las conexiones que también lo tengan activado.
- `profiles.ratings_visible_to_connections`: bool, default **false**, por el mismo motivo. Al contrario que el anterior, no exige que la otra persona lo tenga activado.
- `profiles.age_group_changed_at` y `last_age_group`: cuándo se gastó el único cambio de grupo de edad y, solo mientras no hay fecha de nacimiento, el grupo de la última. Sin este, borrar la fecha y poner otra se saltaría el límite. La regla: [arquitectura.md](arquitectura.md) §2.
- `user_blocks`: una fila por bloqueo hecho, no por pareja: si los dos se bloquean, hay dos y cada uno quita la suya. El índice `(blocked_id)` es para la búsqueda en el otro sentido.
- `follows`: que haya una fila no significa que se vea la actividad, porque se conserva aunque el perfil pase a privado. Se consulta siempre con `FollowService` ([arquitectura.md](arquitectura.md) §2).
- `user_affinities`: las 100 personas más afines a cada usuario, y no todas las parejas, para que la tabla crezca con los usuarios y no con su cuadrado. Por el límite, una pareja puede estar en un solo sentido. No guarda quién no llega al mínimo: que falte una fila no dice por qué.
- `connections`: una fila por pareja, con el id menor en `user_a_id`. Con el CHECK, la clave primaria impide que haya dos en sentidos opuestos. Que exista la fila no basta para decir que están conectadas: [arquitectura.md](arquitectura.md) §2.
- `connection_interests`: los no correspondidos y los que se guardan mientras una conexión no tiene efecto; al conectar y al romper se borran los de los dos. `connection_breaks`: solo mientras dura el plazo en el que quien rompió no le sale a la otra persona.
- `conversations`: una abierta por pareja, y las cerradas hasta que se purgan. `last_position` es la última posición repartida, no el número de mensajes: borrar uno deja el hueco. Un `null` en `user_a_id` o `user_b_id`, y en el `sender_id` de sus mensajes, es alguien que borró su cuenta. Lo pone `DeleteAccountAction` y no la FK: con `nullOnDelete`, al borrar también la otra cuenta quedaría una conversación de nadie.
- `messages.client_id`: lo genera el cliente y lo repite al reintentar; su índice único impide que un envío se duplique. El índice `(conversation_id, position)` sirve la paginación y el sondeo. Un CHECK o un NOT NULL que dependiera de `body` escribiría el texto en los logs al fallar: el máximo lo pone el tipo de la columna. Por eso tampoco hay uno que exija texto o título: lo comprueba `SendMessageRequest`.
- `users.affinity_signature`: huella de los votos con los que se hizo el último cálculo de afines; `null` si está pendiente o no hay nada que calcular. Cómo se usa: [arquitectura.md](arquitectura.md) §2.

## 4. Descartado (no crear)

| Tabla | Motivo |
|---|---|
| `item_translations` | Solo hay español: basta con `name` + `original_title` |
| `item_media` | `images` en jsonb con las claves de licencia es suficiente |
| `item_stats` | Con este tráfico, el bloqueo de fila es breve |
| `user_items` | Rompería unos 30 archivos; ampliar `votes.type` consigue lo mismo |
| `tags`, `tag_provider_map`, `item_tag` | `attributes` jsonb con índice GIN; géneros traducidos con un mapa en `config/catalog.php` |
| `item_relations`, `item_revisions`, `pairwise_votes`, `item_similarities`, `badges`, `sync_runs` | No existen por ahora; `item_relations` está prevista ([../producto/vision.md](../producto/vision.md) §3) y se diseñará con su issue. Para seguir las sincronizaciones bastan los logs y `failed_jobs` |

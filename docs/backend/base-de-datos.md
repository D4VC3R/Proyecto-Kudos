# Base de datos

PostgreSQL 18. Clave primaria UUID en las tablas del dominio, salvo `people`, con un entero interno y el UUID en `uuid`, las que relacionan a dos (`follows`, `user_blocks`, `list_likes`, `item_relations`…) y `person_sources`, con clave compuesta, `vote_import_rows`, con un entero, y `comparison_uses`, con el día. La extensión `pg_trgm` se crea en `0001_01_01_000000_create_users_table.php`.

## 1. Principios

1. **La base de datos propia es la fuente de lectura.** Las APIs externas solo se llaman para importar, refrescar o buscar bajo demanda; nunca al servir una página.
2. **Esquema contenido:** antes que una tabla nueva, se amplía una existente cuando basta (por ejemplo, `votes.type` en lugar de una tabla `user_items`). El §4 recoge lo descartado.
3. **Migraciones nuevas** con un `down()` que funcione (R5).
4. **Datos externos:** se guarda la ficha normalizada (textos en español, atributos, fechas, IDs externos e imágenes reducidas con su licencia). **Nunca** se guarda el payload en bruto (TMDB prohíbe conservarlo más de 6 meses). Lo volátil va solo en Redis, con TTL.
5. **Nombres cortos, no clases de PHP:** las columnas `*_type` guardan los nombres del *morph map* (`AppServiceProvider`) y `notifications.type`, la constante `TYPE` de la notificación. Un modelo nuevo que se guarde en ellas se añade al mapa; cambiar un nombre exige migrar los datos.

## 2. Tablas

| Tabla | Qué guarda |
|---|---|
| `users`, `profiles` | La cuenta y su perfil, 1:1 |
| `categories`, `items`, `item_sources` | El catálogo, y de qué fuente viene cada ítem |
| `people`, `person_sources`, `item_credits` | Quién dirige, crea o actúa en las películas y series, de qué fuente viene y en cuáles |
| `item_relations` | Con qué obras, lugares y sagas de Wikidata se relaciona cada ítem |
| `proposals` | Ítems propuestos por usuarios: la misma forma que `items`, más la revisión |
| `votes` | Notas, *wishlist* y descartados, una fila por usuario e ítem |
| `vote_imports`, `vote_import_rows` | Las importaciones de valoraciones; las filas son temporales y se borran al cerrarla |
| `lists`, `list_items`, `list_likes` | Listas, sus ítems en orden y sus «me gusta» |
| `item_comments` | Comentarios, respuestas y reseñas |
| `kudos_transactions` | Cada suma o resta de kudos; `users.total_kudos` es su caché |
| `user_badges` | Insignias ganadas y su fecha; la clave primaria (`user_id`, `badge`) impide repetirlas |
| `follows`, `user_blocks` | A quién sigue y a quién bloquea cada usuario |
| `user_affinities`, `soulmate_dismissals` | Las personas afines a cada usuario y las que ha descartado |
| `connection_interests`, `connections`, `connection_breaks` | Quién quiere conectar con quién, las conexiones y las rotas |
| `conversations`, `messages` | El chat |
| `reports` | Los reportes y su resolución |
| `notifications` | Los avisos |
| `push_subscriptions` | Los navegadores que reciben avisos *push*: la dirección de su servicio *push* y las claves con las que se cifra lo que se les envía |
| `comparison_uses` | Cuántas comparaciones se han visto cada día con un enlace. Sin ids de nadie, así que no entra en la exportación ni en el borrado de la cuenta |
| Otras | spatie (roles y permisos), `sessions`, `cache`, `jobs`, `failed_jobs` |

Las columnas, los índices y las claves ajenas de una tabla los da `./vendor/bin/sail artisan db:table <tabla>`. Al borrar un usuario, un ítem, una lista o una conversación, lo suyo cae por la FK; las referencias a quien creó, revisó, moderó o denunció algo quedan a `null`.

## 3. Detalle por tabla

Lo que no se ve en el esquema: reglas, formatos, índices con un motivo y restricciones CHECK.

### Ítems

| Columna | Notas |
|---|---|
| `description` | Puede faltar, pero entonces la ficha nunca llega al umbral de la cola y los destacados (`ItemQualityScorer`). Nunca se rellena con plantillas |
| `description_source` | `tmdb`, `steam`, `wikipedia_es`, `wikidata` o `manual` (IGDB solo tiene sinopsis en inglés y nunca se guarda) |
| `description_url` | Obligatoria si el texto viene de Wikipedia (CC BY-SA) |
| `vote_avg`, `bayes_score` | Media simple y media bayesiana, de 0 a 100; las calcula `ItemStatsService` ([ADR 0001](../adr/0001-ranking-bayesiano.md)) |
| `quality_score` | 0–100; la calcula `ItemQualityScorer` ([ADR 0002](../adr/0002-quality-score.md)) |
| `slug` | `{nombre-en-slug}-{año}`, con sufijo si colisiona. Obligatorio |
| `category_id` | Obligatoria. Una categoría con ítems, aunque estén borrados (*soft delete*), no se puede borrar (`ON DELETE RESTRICT`) |
| `name`, `original_title` | El título en español y el original |
| `released_at` | Base de «Novedades» y de los avisos de la *wishlist* |
| `attributes` | Según `categories.attribute_schema` |
| `popularity` | Popularidad **externa** (TMDB `popularity`, IGDB `max(hypes, total_rating_count)`) |
| `wikidata_id` | QID, único. El importador solo cruza por él dentro de la misma categoría |
| `gallery` | jsonb: hasta 10 imágenes sin el banner, `{thumb, large}`. Son URL del CDN de la fuente, nunca archivos nuestros. En un destino son hasta 5 fotos de Commons, con `license`, `author` y `source_url` |
| `gallery_synced_at` | Búsqueda de las fotos de un destino, también si no había. Con `null` se repite en la siguiente pasada de `catalog:sync-place-photos` |
| `discarded_photos` | jsonb: páginas de Commons de las fotos de un destino que no deben volver, porque las ha descartado un admin o se ha cambiado la portada |
| `trailer` | jsonb: `{youtube_id, name, language}` o `null`. Siempre de YouTube; `language` es `null` en los videojuegos (IGDB no lo dice) |
| `landmarks` | jsonb: hasta 12 lugares de interés de un destino, los más conocidos primero, `{name, is_world_heritage, wikipedia_url, image_url, license, author, source_url}`. `image_url` es de la CDN de Wikimedia. `null` si no es un destino o aún no se han pedido. Sin tabla propia: no tienen ficha ni votos |
| `watch_providers` | jsonb: dónde ver una película o serie en España, `{link, subscription, free, rent, buy}`, con listas de `{id, name, logo_url}`. Vacío (`[]`) si no está en ninguna plataforma y `null` si no se ha consultado; la API devuelve `null` en los dos casos. Sin tabla propia ni índice: el filtro de `GET /api/items` recorre el índice del orden elegido hasta llenar la página, y un GIN hacía más lento el caso habitual, el de las plataformas con muchos títulos |
| `watch_providers_synced_at` | Última consulta de las plataformas, también si no había ninguna |
| `climate` | jsonb: clima de un destino, `{temperatures, precipitation, period, version, accessed_on}`, con las medias de enero a diciembre en °C y en mm al mes. `accessed_on` es la fecha de esos datos, para citarlos. `null` si no se ha consultado o la fuente no tiene dato de algún mes |
| `climate_synced_at` | Consulta del clima, también si no había. Solo se hace una vez: para repetirla, se pone a `null`, y la ficha conserva el clima anterior mientras tanto |
| `last_synced_at` | Última sincronización con el proveedor principal |
| `search_text` | `name` y `original_title` normalizados para la búsqueda (`SearchText`): una línea por cada forma de escribirlos. La calcula el modelo al guardar. Se normaliza en PHP para no depender de la extensión `unaccent` |

**Índices:** cada orden del listado tiene el suyo, `(category_id, status, <columna>)`: `bayes_score`, `quality_score`, `released_at`, `popularity`, `vote_count` (el orden `votes`) y `created_at` (el orden `recent`). `released_at` tiene dos porque los ítems sin fecha van siempre al final: el normal sirve el orden ascendente y el de `DESC NULLS LAST`, el descendente. El parcial `items_live_category_id_status_index`, con `WHERE deleted_at IS NULL`, permite contar los ítems por categoría sin leer la tabla. El de trigramas de `search_text` sirve la búsqueda; los de `name` y `original_title`, el emparejamiento de los votos importados y la búsqueda de un texto que solo tiene signos. El GIN de `attributes`, los filtros.

**`items.images`** (jsonb, array): cada entrada guarda `disk`, `alt`, `order`, las rutas de sus variantes (`variants.thumb` y `variants.banner`), `meta` (las dimensiones de la imagen original y su color dominante), `role` (`poster`/`banner`), `license` (`"© titular de derechos"`, `"CC BY-SA 4.0"`, `"Dominio público"`…), `author` (nullable) y `source_url`.

### Fuentes externas (`item_sources`)

- `(provider, external_id)` es único. En TMDB el ID lleva el tipo (`movie:603`, `tv:1399`), porque los de películas y series se solapan.
- `is_primary`: el proveedor que manda; uno por ítem. `steam` es siempre secundaria, solo para la descripción, y `wikidata` lo es salvo en destinos.
- `url`: la ficha pública en la fuente.

### Personas (`people`, `person_sources`, `item_credits`)

- `uuid` es el id que sale de la aplicación. `id` es interno, solo para las relaciones: en las personas más antiguas coincide con el de TMDB, pero nunca se usa como tal.
- `person_sources` tiene el ID de la persona en cada fuente (hoy, solo TMDB), y por él se la reconoce al importar. `(provider, external_id)` es único, y cada persona tiene uno por fuente.
- El disparador `people_add_tmdb_source` solo sirve a la versión de la aplicación anterior a `person_sources`, que guarda a las personas con su ID de TMDB. Se quita, con su función, cuando ya no haya que volver a ella.
- `slug`: se pone con la primera ficha y ya no cambia, aunque la ficha se vacíe, para no romper los enlaces. Que haya `slug` no significa que haya ficha: eso lo dice `Person::withProfile()` (ficha pedida y `catalog.people.min_titles` títulos visibles).
- `search_text`: el `name` normalizado, como en `items`, con su índice de trigramas. Admite `null` porque la versión anterior de la aplicación guarda a las personas sin él: a esas no se las encuentra hasta que se vuelven a guardar o importar.
- `last_synced_at` es la última vez que TMDB dio el nombre y la foto, y `profile_synced_at`, la última vez que dio la ficha. La purga mira las dos por separado.
- `biography_source`: `tmdb` o `wikipedia_es`. Nunca se guarda en inglés.
- `photo_path`: la ruta en la CDN de TMDB. No se descarga ninguna foto.
- `item_credits.role`: `director`, `creator` o `cast`. Una persona puede tener varios en el mismo ítem.
- `item_credits.position`: el orden en la ficha del ítem. Con `null`, la relación solo se conoce por los créditos de la persona: cuenta para su filmografía y para el mínimo de títulos, pero no sale en la ficha del ítem.

### Relaciones (`item_relations`)

- `target_wikidata_id` es el QID de destino, no un ítem, y puede no estar en el catálogo. El cruce con `items.wikidata_id` se hace al consultar: la misma fila sirve en los dos sentidos, y la relación aparece sola cuando el otro ítem se importa.
- `type`: `set_in` (ambientada en), `based_on` (basada en) o `saga`. Una saga son los ítems que comparten el QID de tipo `saga`.
- La única fuente es Wikidata: `catalog:sync-relations` sustituye las filas de cada ítem, así que cualquier otra se perdería, y una que se borre a mano vuelve. Para quitar una que está mal: [pipeline-catalogo.md](../integraciones/pipeline-catalogo.md).

### Propuestas

- `item_id`: el ítem que se creó al aceptarla. Las aceptadas antes de existir la columna se unieron por autor, nombre y categoría, y las dudosas se quedaron a `null`.

### Categorías

- `is_active`: las inactivas no salen en la portada ni en la API pública.
- `icon`: el icono de lucide (`clapperboard`, `gamepad-2`, `map-pin`) para los *placeholders*.

**Formato de `attribute_schema`.** Tipos posibles: `string`, `integer`, `number` (con decimales), `minutes`, `date`, `tags` (array de strings), `coordinates` (`{lat, lng}`) y `url`. La unidad de un número no va en el esquema: la pone el frontend según la clave (`KEY_FORMATTERS` de `attributes.js`).

```json
[
  { "key": "year",      "label": "Año",       "type": "integer", "filterable": true,  "show_in_card": true },
  { "key": "runtime",   "label": "Duración",  "type": "minutes", "filterable": true,  "show_in_card": false }
]
```

`CategorySeeder` siembra el esquema de cada categoría desde la constante `ATTRIBUTE_SCHEMA` de su proveedor (`TmdbMovieProvider`, `TmdbTvProvider`, `IgdbGameProvider` y `WikidataPlaceProvider`).

La migración de datos `activate_videojuegos_category` (`2026_11_04_000000`) activa `videojuegos` y le pone ese esquema en las bases sembradas antes de que la categoría existiera (el panel de administración no permite activarla). Si la categoría no existe no hace nada, y su `down()` la devuelve a inactiva y con `attribute_schema = []`.

### Votos

`votes.type` está limitado por la restricción `votes_type_check`, y `votes_rating_by_type_check` exige la nota en `vote` y la prohíbe en los demás:

```sql
CHECK (type IN ('vote', 'want', 'not_interested'))
CHECK ((type = 'vote') = (rating IS NOT NULL))
```

- `vote` = lo conozco y lo valoro (nota obligatoria);
- `want` = me interesa (*wishlist*);
- `not_interested` = no me interesa.

La migración `enforce_vote_and_item_rules` no corrige las filas que incumplen estas reglas o las de `items`: se detiene sin cambiar nada y dice cuáles son. Por qué hay tipos de voto y no una tabla de *wishlist*: [../adr/0005-votacion-dos-pasos-wishlist.md](../adr/0005-votacion-dos-pasos-wishlist.md).

La nota se guarda en `rating` (0–100, con la restricción `votes_rating_check`). Un 0 es una nota; sin nota es `null`: [../adr/0008-escala-0-100.md](../adr/0008-escala-0-100.md).

`vote_imports.summary` empieza con lo que se sabe al leer el archivo o las listas de TMDB (`total`, `episodes`, `invalid`) y, al cerrarse la importación, añade las filas de cada estado. Mientras está en curso, ese recuento sale de `vote_import_rows`. El flujo: [dominios.md](dominios.md).

Una importación en curso por usuario: índice parcial único `vote_imports_active_unique`. En `vote_import_rows`, `rating` está en la escala del archivo (`vote_imports.scale`) y, si es nulo, el título va a la *wishlist*; `candidates` solo se rellena si hubo dudas; `match` es el título encontrado, y `search_text`, los dos títulos (el del archivo y el encontrado) para filtrar la lista.

### Listas

- `visibility`: `public`, `unlisted` o `private` (por defecto).
- `hidden_by_moderation_at`: la moderación ocultó la lista y el dueño no puede volver a publicarla.
- `published_at`: primera vez que se hizo pública, o null si nunca lo ha sido. Las que ya lo eran al crear la columna llevan su `created_at`.
- `cover_item_id`: si el ítem se borra, queda a null y la lista sigue.

### Comunidad

- `item_comments.parent_id`: el comentario al que responde. Un solo nivel de respuestas, validado en el Form Request.
- `item_comments.vote_id`: si tiene valor, el comentario es una reseña; si se borra el voto, queda como comentario. Máximo una por usuario e ítem: validado en el Form Request y garantizado por el índice parcial único `item_comments_review_unique` sobre `(item_id, user_id) WHERE vote_id IS NOT NULL AND deleted_at IS NULL`.
- `item_comments.user_id` nullable: un comentario con `user_id` nulo es un comentario anonimizado al borrar la cuenta de su autor (texto `[comentario eliminado]`). La FK `item_comments_user_id_foreign` (`cascadeOnDelete`) se conserva. El `down()` de su migración borra los comentarios anonimizados (y sus respuestas, por la FK `parent_id`) antes de volver a `NOT NULL`.
- `reports`:
  - `reporter_id` queda a null si quien reporta borra su cuenta;
  - `reportable_type`: `comment`, `list`, `user` o `message`, los mismos valores que en la API;
  - `reason`: `spam`, `odio`, `acoso`, `ilegal`, `spoiler` u `otro`; `status`: `pending`, `resolved` o `dismissed`;
  - `message_copy` y `message_author_id`, solo en los reportes de mensajes: la copia que ve la administración y su autor. Las dos pasan a `null` a los 12 meses;
  - índice parcial único `reports_pending_unique`: un usuario no repite un reporte pendiente del mismo contenido.
- `notifications`: la tabla estándar de Laravel con `uuidMorphs('notifiable')` en lugar de `morphs` (los usuarios son UUID; con `morphs` el `notifiable_id` sería bigint y el INSERT fallaría).

### Usuarios y perfiles

- `users.email`: nullable, porque es un dato opcional del perfil. El `down()` de esa migración pone `<id>@sin-correo.invalid` a las cuentas sin correo.
- `users.username`: único y obligatorio. Es el único nombre de la cuenta.
- `users.privacy_accepted_at`: se rellena en el registro.
- `users.comparison_code`: código del enlace para comparar gustos; `null` si no hay ninguno. Es una columna y no una tabla porque cada cuenta tiene como mucho un enlace, y así se borra con ella.
- `profiles.interests`: los slugs de categoría elegidos en el onboarding.
- `profiles.watch_provider_ids`: los ids de TMDB de las plataformas de vídeo que usa la persona, para el filtro «En mis plataformas» de Explorar. Son privados: no salen en el perfil público.
- `profiles.is_public`: **false** por defecto (privacidad por defecto, [../legal/cumplimiento.md](../legal/cumplimiento.md) §4).
- `profiles.show_dna`: **false** por defecto, por el mismo motivo. Enseña el ADN cultural en el perfil público; con el perfil privado no tiene efecto.
- `profiles.soulmates_enabled`: **false** por defecto, por el mismo motivo. Solo puede ser `true` con fecha de nacimiento.
- `profiles.wishlist_matches_enabled`: **false** por defecto, por el mismo motivo. Solo tiene efecto con las conexiones que también lo tengan activado.
- `profiles.ratings_visible_to_connections`: **false** por defecto, por el mismo motivo. Al contrario que el anterior, no exige que la otra persona lo tenga activado.
- `profiles.social_settings_decided`: la persona ya ha decidido sobre las funciones sociales, también si las dejó desactivadas. Tocar cualquiera de los cinco interruptores anteriores lo pone a `true`; quien ya tenía alguno activado cuando se creó la columna cuenta como decidido.
- `profiles.getting_started_dismissed`: ha cerrado «Completa tu Kudos». Completarla no lo cambia.
- `profiles.push_connections`, `push_messages` y `push_releases`: `null` por defecto, que es «aún no ha elegido» y cuenta como `false`. Distinguirlo permite encenderlas con el primer dispositivo sin tocar las que la persona haya apagado.
- `profiles.push_offer_dismissed`: ha cerrado la oferta de activar los avisos o los ha activado alguna vez. Va en la cuenta, y no en el navegador, para ofrecerlos una sola vez.
- `push_subscriptions.endpoint`: único entre todas las cuentas, porque un navegador avisa a una sola.
- `profiles.age_group_changed_at` y `last_age_group`: cuándo se gastó el único cambio de grupo de edad y, solo mientras no hay fecha de nacimiento, el grupo de la última. Sin este, borrar la fecha y poner otra se saltaría el límite. La regla: [dominios.md](dominios.md).
- `user_blocks`: una fila por bloqueo hecho, no por pareja: si los dos se bloquean, hay dos y cada uno quita la suya. El índice `(blocked_id)` es para la búsqueda en el otro sentido.
- `follows`: que haya una fila no significa que se vea la actividad, porque se conserva aunque el perfil pase a privado. Se consulta siempre con `FollowService` ([dominios.md](dominios.md)).
- `user_affinities`: las 100 personas más afines a cada usuario, y no todas las parejas, para que la tabla crezca con los usuarios y no con su cuadrado. Por el límite, una pareja puede estar en un solo sentido. No guarda quién no llega al mínimo: que falte una fila no dice por qué.
- `connections`: una fila por pareja, con el id menor en `user_a_id`. Con el CHECK, la clave primaria impide que haya dos en sentidos opuestos. Que exista la fila no basta para decir que están conectadas: [dominios.md](dominios.md).
- `connection_interests`: los no correspondidos y los que se guardan mientras una conexión no tiene efecto; al conectar y al romper se borran los de los dos. `connection_breaks`: solo mientras dura el plazo en el que quien rompió no le sale a la otra persona.
- `conversations`: una abierta por pareja (índice parcial único `conversations_open_unique` y el mismo CHECK que `connections`), y las cerradas hasta que se purgan. `last_position` es la última posición repartida, no el número de mensajes: borrar uno deja el hueco. Un `null` en `user_a_id` o `user_b_id`, y en el `sender_id` de sus mensajes, es alguien que borró su cuenta. Lo pone `DeleteAccountAction` y no la FK: con `nullOnDelete`, al borrar también la otra cuenta quedaría una conversación de nadie.
- `messages.client_id`: lo genera el cliente y lo repite al reintentar; su índice único impide que un envío se duplique. El índice `(conversation_id, position)` sirve la paginación y el sondeo. Un CHECK o un NOT NULL que dependiera de `body` escribiría el texto en los logs al fallar: el máximo lo pone el tipo de la columna. Por eso tampoco hay uno que exija texto o título: lo comprueba `SendMessageRequest`.
- `users.affinity_signature`: huella de los votos con los que se hizo el último cálculo de afines; `null` si está pendiente o no hay nada que calcular. Cómo se usa: [dominios.md](dominios.md).

## 4. Descartado (no crear)

| Tabla | Motivo |
|---|---|
| `item_translations` | Solo hay español: basta con `name` + `original_title` |
| `item_media` | `images` en jsonb con las claves de licencia es suficiente |
| `item_stats` | Con este tráfico, el bloqueo de fila es breve |
| `user_items` | Rompería unos 30 archivos; ampliar `votes.type` consigue lo mismo |
| `tags`, `tag_provider_map`, `item_tag` | `attributes` jsonb con índice GIN; géneros traducidos con un mapa en `config/catalog.php` |
| `item_revisions`, `pairwise_votes`, `item_similarities`, `sync_runs` | No existen por ahora. Para seguir las sincronizaciones bastan los logs y `failed_jobs` |

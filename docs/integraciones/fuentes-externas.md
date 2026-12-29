# Fuentes externas

Verificado el 26-10-2026 con la documentación y los términos oficiales (IGDB, RAWG y Steam, el 02-11-2026; MusicBrainz, ListenBrainz y Cover Art Archive, el 25-12-2026). **Antes de integrar una fuente, vuelve a comprobar sus términos.** Si han cambiado, para y avisa al humano.

## 1. Reglas (OBLIGATORIAS)

1. Solo planes gratuitos para uso no comercial: sin pruebas que caduquen ni tarjeta.
2. Nunca se llama a una API desde el frontend ni al servir una página; solo desde jobs y comandos (importar, refrescar, buscar bajo demanda). Única excepción: los dos pasos con los que se conecta una cuenta de TMDB (§4).
3. User-Agent identificativo en todas las peticiones (`config('catalog.user_agent')`). Sin él, Wikimedia baja a 10 peticiones por minuto. Puede llevar un correo de contacto, así que NASA POWER, que no lo pide, recibe siempre el genérico (`catalog.generic_user_agent`).
4. Limitación de peticiones por proveedor (`RateLimiter` de Redis o el middleware de job `RateLimited`), siempre por debajo del límite publicado.
5. Reintentos con *backoff* ante 429 y 5xx. **Un 404 no se reintenta.** MusicBrainz es la excepción: sus 503 duran minutos, así que el cliente no insiste y el job vuelve a la cola ([pipeline-catalogo.md](pipeline-catalogo.md) §6).
6. **TMDB:**
   - nada se guarda más de 6 meses sin refrescar (incluidas las imágenes);
   - nunca se guarda el payload en bruto;
   - si se revoca la clave, se borran sus datos.
7. **Prohibido** usar portadas de iTunes/Apple. Las de los álbumes salen solo de Cover Art Archive, que no da ninguna licencia: se usan con las condiciones de [cumplimiento.md](../legal/cumplimiento.md) §2.
8. **Nunca** se guarda una sinopsis en inglés de TMDB o IGDB. Única excepción: la descripción de Steam en inglés, como **último recurso** de la cadena de videojuegos, después de Wikipedia ES y Wikidata. En Steam, `l=spanish` devuelve el inglés sin avisar cuando no hay traducción: se detecta con `supported_languages` (§4).
9. Atribución visible según [../legal/cumplimiento.md](../legal/cumplimiento.md) §1.

## 2. Fuentes aprobadas

| Fuente | Uso | Acceso | Límites | Condiciones | Español |
|---|---|---|---|---|---|
| **TMDB** | Películas y series: ficha, imágenes, géneros, novedades | Gratis no comercial; `TMDB_API_TOKEN` (v4) | ~40 peticiones/s ([docs](https://developer.themoviedb.org/docs/rate-limiting)) | Máx. 6 meses almacenado; logo y aviso de no respaldo ([términos](https://www.themoviedb.org/api-terms-of-use)) | Excelente con `language=es-ES` |
| **JustWatch** (vía TMDB) | Dónde ver cada película y serie en España | `watch/providers` de TMDB, con el mismo token; no se pide nada a JustWatch | Los de TMDB | Citar a JustWatch como fuente es obligatorio: si no, TMDB retira el acceso ([documentación](https://developer.themoviedb.org/reference/movie-watch-providers), revisada el 24-12-2026). Los 6 meses de TMDB también valen aquí | Región `ES` |
| **Wikidata** | Cruce de IDs, etiquetas es, P625, P18, enlace a eswiki | Libre | SPARQL: 60 s por consulta, 5 en paralelo por IP ([manual](https://www.mediawiki.org/wiki/Wikidata_Query_Service/User_Manual)) | CC0 | La etiqueta `es` suele faltar en lo reciente: resuelve `es` → `mul` → `en` |
| **Wikipedia ES** | Descripción en español | Libre | 200 peticiones/min con User-Agent ([límites](https://www.mediawiki.org/wiki/Wikimedia_APIs/Rate_limits)) | CC BY-SA: atribución y enlace por ítem | Muy buena donde hay entrada |
| **Wikimedia Commons** | Fotos de lugares | Libre | Como Wikipedia | Licencia y autor **por archivo**, guardados y visibles | — |
| **NASA POWER** | Clima mensual de los destinos | Libre, sin clave | No los publica; avisa con un 429 ([docs](https://power.larc.nasa.gov/docs/services/api/)). Usamos 1 petición cada 2 s | CC BY 4.0, sin restricciones de uso ([registro de AWS](https://registry.opendata.aws/nasa-power/); la web de POWER no publica una licencia propia). Hay que citar el proyecto, el servicio, su versión y la fecha de acceso ([cómo citar](https://power.larc.nasa.gov/docs/referencing/)); el logotipo de la NASA no se puede usar ni dar a entender su respaldo ([normas](https://www.nasa.gov/nasa-brand-center/images-and-media/)). Revisado el 24-12-2026 | — |
| **IGDB** | Videojuegos: ficha, portada, capturas, plataformas, desarrolladoras, popularidad, novedades | Gratis no comercial con Twitch (`IGDB_CLIENT_ID`/`SECRET`) | 4 peticiones/s, 8 abiertas; usamos 3/s (la ventana del `RateLimiter` es fija y puede haber ráfagas) | Permite y prefiere cachear y almacenar; los datos se conservan si se acaba la relación; atribución visible y fija (FAQ de [api-docs.igdb.com](https://api-docs.igdb.com)) | Inglés: géneros con mapa propio; el texto sale de Steam o Wikipedia ES |
| **Steam Store** (`appdetails`) | Videojuegos: **solo** la descripción corta (en español; en inglés, como último recurso) | Libre, sin clave; endpoint **no documentado** | ~200 peticiones / 5 min por IP (dato de la comunidad); usamos 1 cada 2 s (150 cada 5 min, por debajo del límite; la ventana del `RateLimiter` es de segundos enteros) | Sin licencia explícita del texto (es del editor): solo `short_description`, atribuida y con enlace a la tienda; enlaces sin `nofollow` y sin sugerir respaldo de Valve ([términos de la Web API](https://steamcommunity.com/dev/apiterms)) | Bueno en los juegos traducidos; si no, devuelve inglés sin avisar |
| **MusicBrainz** | Álbumes: título, artista, fecha y tipo | Libre, sin clave; pide un User-Agent con contacto | 1 petición/s por IP; por encima rechaza **todas** con un 503, que también da por carga global ([límites](https://musicbrainz.org/doc/MusicBrainz_API/Rate_Limiting)). Usamos 1 cada 2 s: la ventana del `RateLimiter` es de segundos enteros | API gratis para uso no comercial. El núcleo es CC0; **las etiquetas, también los géneros, son CC BY-NC-SA y nunca se piden** ([licencia](https://musicbrainz.org/doc/About/Data_License)) | No tiene textos: la descripción sale de Wikipedia ES |
| **ListenBrainz** | Popularidad de los álbumes: oyentes | Libre, sin clave | 30 peticiones cada 10 s, según sus cabeceras; usamos 2/s | CC0 | — |
| **Cover Art Archive** | Portadas de los álbumes | Libre, sin clave | No los publica; usamos 1 petición/s | **Sin licencia:** los derechos son de sus titulares y se usan «at your own risk» ([documentación](https://musicbrainz.org/doc/Cover_Art_Archive)). Aceptado por el humano el 25-12-2026 con las condiciones de [cumplimiento.md](../legal/cumplimiento.md) §2 | — |
| **Tiles de OSM** | Mapa de destinos (Leaflet) | Libre | Sin uso masivo ni descarga offline | "© OpenStreetMap contributors" ([política](https://operations.osmfoundation.org/policies/tiles/)) | — |

## 3. Descartadas

| Fuente | Motivo |
|---|---|
| iTunes / Apple | Su arte solo puede usarse para promocionar la tienda. Las portadas de álbumes del antiguo volcado lo incumplían, y se borró |
| RestCountries | La v3.1 está deprecada; la v5 pide clave (500 peticiones al mes). Los países salen de Wikidata |
| Nominatim | 4 peticiones/min para scripts e innecesario: las coordenadas salen de P625 |
| LibreTranslate en el servidor | Necesita 2–4 GB de RAM |
| Jikan | *Scraper* no oficial. Si vuelve el anime, AniList (30 peticiones/min) |
| Google Books / Open Library | Solo si vuelven los libros. Open Library prohíbe la descarga masiva por API y remite a sus volcados; Google Books prohíbe guardar copias permanentes ([estudio](estudio-categoria-nueva.md) §2) |
| Commons para portadas | Commons borra las portadas con copyright; solo sirve para lugares y dominio público |
| RAWG | Solo en inglés y sin nada que no tenga IGDB; exige un enlace en **cada página** con sus datos y prohíbe la redistribución y la publicación sin consentimiento escrito (§4.3 y §6.2 de sus [términos](https://rawg.io/tos_api)). Descartada |
| Steam como fuente principal de videojuegos | Sin exclusivos de consola (Nintendo), `platforms` solo de PC, sin listado limpio de novedades y endpoint no documentado. Solo se usa para la descripción |
| Portadas de categoría (carteles y capturas de Amazon/IMDb, Empire, IGN) | Sin licencia para redistribuirlas. Portadas de categoría: ninguna; el frontend pinta el icono |
| Open-Meteo | No da medias mensuales: hay que calcularlas con años de datos diarios. Con 10 años por destino y sus límites (600 llamadas por minuto, 5.000 por hora y 10.000 al día), la carga duraría unos 2 meses (estimación). Además, su [página de precios](https://open-meteo.com/en/pricing) se contradice sobre si los históricos entran en el plan gratuito. A su favor, más detalle en costa y montaña que NASA POWER |

## 4. Endpoints

**TMDB** (`https://api.themoviedb.org/3`, `Authorization: Bearer {TMDB_API_TOKEN}`):
- Detalle: `GET /movie/{id}` y `GET /tv/{id}`, con `?language=es-ES&append_to_response=external_ids,credits,images,videos,watch/providers`. Las series llevan `aggregate_credits` en lugar de `credits`, que solo trae el reparto de la última temporada; sus creadores y cadenas vienen en el propio detalle. `external_ids.wikidata_id` da el QID.
- Novedades y populares: `/movie/now_playing`, `/movie/upcoming`, `/movie/popular`, `/tv/on_the_air` y `/tv/popular`, con `language=es-ES&region=ES`.
- Búsqueda: `/search/movie` y `/search/tv`, con `?query=…&language=es-ES`.
- Por ID de IMDb: `/find/{imdb_id}?external_source=imdb_id&language=es-ES` (importación de valoraciones).
- La misma búsqueda con `language=en-US`, solo en esa importación y solo para comparar títulos: los archivos suelen traer el título en inglés y es-ES responde con el español y el original. Nada de esa respuesta se guarda.
- Personas: `GET /person/{id}`, con el ID de `person_sources` y `?language=es-ES&append_to_response=combined_credits,external_ids`.
  - Biografía: la de TMDB en español; si está vacía, el resumen de Wikipedia ES del QID de `external_ids`, con su atribución (CC BY-SA); si tampoco, ninguna. **Nunca** en inglés.
  - De los créditos de una serie no cuenta la dirección, que es de episodios.
  - Fotos: enlazadas desde el CDN, en `w185` y `h632`.
- Géneros: `/genre/movie/list` y `/genre/tv/list`, con `?language=es-ES`.
- Países de una película (`production_countries`): se guarda el nombre que `intl` da a su código, no el código. Su destino se busca al revés, del nombre al código y de este al QID (`Country`), sin pedir nada a TMDB. Se reconocen los nombres en español y en inglés, porque la imagen de producción no traía los datos de ICU en español. Una película guardada en inglés pasa al español al refrescarse.
- Imágenes: `https://image.tmdb.org/t/p/w780{poster_path}` y `/w1280{backdrop_path}`.
- Galería: `include_image_language=null` deja solo los fondos sin texto. Se enlazan en `w780` y `w1280`.
- Tráiler: el de tipo `Trailer` en español o, si no hay, en el idioma original o en inglés; dentro del mismo idioma, el oficial. `include_video_language` lleva una lista fija de idiomas (`AbstractTmdbProvider::VIDEO_LANGUAGES`) porque el original aún no se conoce al pedir el detalle. No admite todos: con los 187 de TMDB responde 200 sin ningún vídeo.
- Dónde verla: `GET /movie/{id}/watch/providers` y `GET /tv/{id}/watch/providers`; también viene en el detalle. De `results.ES` se usan `flatrate` (suscripción), `free` y `ads` (juntas, como gratis), `rent` y `buy`. TMDB no da enlaces a cada plataforma: solo `link`, su página con las opciones. Los logotipos se enlazan desde el CDN en `w92`.
- Si `overview` es-ES está vacío, se usa la cadena de la descripción. **Nunca** se guarda la sinopsis en inglés.

**Cuenta de TMDB** (`https://api.themoviedb.org/4`), para importar las notas de quien da permiso:

| Paso | Endpoint | Con qué token |
|---|---|---|
| Pedir permiso | `POST /auth/request_token` con `redirect_to` | `TMDB_API_TOKEN` |
| Aprobarlo (en el navegador) | `https://www.themoviedb.org/auth/access?request_token={token}` | – |
| Cambiarlo por el de la cuenta | `POST /auth/access_token` con `request_token` → `access_token` y `account_id` | `TMDB_API_TOKEN` |
| Leer las listas | `GET /account/{account_id}/movie/rated`, `/tv/rated`, `/movie/watchlist` y `/tv/watchlist`, con `page` y `language=es-ES` | El de la cuenta |
| Retirar el permiso | `DELETE /auth/access_token` con `access_token` | `TMDB_API_TOKEN` |

- **Por qué se llama a TMDB durante la petición:** al empezar, el navegador necesita el *request token* para ir a TMDB; al volver, la persona tiene que saber en el momento si el permiso vale. Son una llamada corta cada una. Las listas se leen en un job.
- El *request token* caduca a los 15 minutos y vive en la sesión que lo pidió. **Nunca se acepta del cliente:** con el de otra persona se importarían sus notas.
- El permiso de TMDB es siempre de lectura y escritura: no ofrece uno de solo lectura. Kudos solo lee, y lo retira en cuanto termina de leer, falle o no. No se guarda: va cifrado en los jobs (`ShouldBeEncrypted`).
- Un *request token* rechazado, caducado o usado responde 401 o 422, y no se importa nada.

**IGDB** (`POST https://api.igdb.com/v4/{endpoint}` con Apicalypse; cabeceras `Client-ID` y `Authorization: Bearer {token}`):
- Token: `POST https://id.twitch.tv/oauth2/token` con `client_id`, `client_secret` y `grant_type=client_credentials` en el **cuerpo** del formulario (nunca en la URL), cacheado hasta un minuto antes de que caduque; ante un 401 se renueva y se repite una vez.
- `games`: `fields name,slug,first_release_date,cover.image_id,screenshots.image_id,artworks.image_id,videos.name,videos.video_id,genres.name,platforms.name,involved_companies.company.name,involved_companies.developer,hypes,total_rating_count,external_games.external_game_source,external_games.uid;`.
- Popularidad: `popularity = max(hypes, total_rating_count)`. Un juego sin estrenar no tiene valoraciones; sus `hypes` (seguidores antes del lanzamiento) son la única señal de interés.
- Steam en `external_games`: el `uid` de la entrada cuyo `external_game_source` es Steam, que es el ID **1** en `/external_game_sources` (el campo `category` está deprecado). Confirmado con la API real el 02-11-2026.
- Qué juegos entran: `game_type = (0,4,8,9,10)` (juego principal, expansión independiente, remake, remaster y juego ampliado; IDs de `/game_types`, confirmados con la API real el 02-11-2026) y `version_parent = null` (fuera DLC, mods, packs, ediciones y ports).
- `fetchNew`: dos listados intercalados por páginas de 50. Novedades: `first_release_date` entre hoy − 90 días y hoy + 90 días y `(hypes > 0 | total_rating_count > 0)`, `sort hypes desc`. Populares: `total_rating_count > 0`, `sort total_rating_count desc`.
- QID de Wikidata: Action API con `list=search&srsearch=haswbstatement:P5794={slug}` y, si no hay resultado único, `haswbstatement:P1733={appid}` (probado con Hades el 02-11-2026: ambas dan Q59756366).
- Imágenes: `https://images.igdb.com/igdb/image/upload/t_1080p/{image_id}.jpg` para la portada (~810×1080) y para la captura (1920×1080). Se pide `t_1080p` porque la columna del póster de la ficha (360 px) necesita ≥ 540 px y 720 a densidad 2: `t_cover_big` (264) se veía pixelada y `t_cover_big_2x` (528) o `t_720p` (540) no llegan. `MediaManager` reduce después a `thumb` (400) y `banner` (1280) y nunca amplía.
- Galería: primero las capturas y después las ilustraciones (`artworks`), enlazadas en `t_screenshot_med` y `t_1080p`.
- Tráiler: el vídeo que se llama «Trailer» o, si no, el primero. IGDB no da el idioma ni el sitio: `video_id` es el ID de YouTube.

**Steam Store** (sin clave):
- `GET https://store.steampowered.com/api/appdetails?appids={appid}&l=spanish&cc=es` → `{"<appid>": {"success": true, "data": {…}}}`; `success: false` equivale a un 404. Un solo *appid* por petición.
- Solo se usa `data.short_description` (texto plano, puede traer entidades HTML). Una sola petición por juego: si `data.supported_languages` (HTML, con `l=spanish` en español) no contiene "Español", el texto está en inglés y solo sirve de último recurso.
- Ficha pública: `https://store.steampowered.com/app/{appid}/`. La URL de la descripción de respaldo en inglés lleva `?l=english` (la tienda en inglés, donde está ese texto).

**Wikidata:**
- `https://www.wikidata.org/wiki/Special:EntityData/{QID}.json`, o `wbgetentities` con `ids={QID}&props=labels|descriptions|sitelinks|claims&languages=es|mul|en`.
- Enlace a eswiki: usa **siempre** `sitelinks.eswiki.title`; nunca lo adivines (`Dredge_(videojuego)` da 404, la entrada real es `Dredge`).

| Propiedad | Significado |
|---|---|
| P4947 / P4983 | ID de TMDB (película / serie) |
| P5794 | IGDB (*slug*) |
| P9968 | RAWG |
| P1733 | Steam |
| P625 | Coordenadas |
| P36 | Capital |
| P576 | Fecha de disolución |
| P18 | Imagen |
| P17 | País |
| P1082 | Población |
| P2046 | Superficie |
| P2044 | Altitud |
| P37 | Idioma oficial |
| P38 | Moneda |
| P421 | Huso horario |
| P1549 | Gentilicio |
| P571 | Fundación |
| P31 | Instancia de |
| P131 | Situado en |
| P144 | Basado en |
| P840 | Ambientado en |
| P179 | Saga (parte de la serie) |
| P1435 | Protección patrimonial (Q9259: Patrimonio de la Humanidad) |
| P436 | ID de álbum (*release group*) de MusicBrainz |
| P136 | Género |
| P175 | Intérprete |
| P27 / P495 | Nacionalidad / país de origen (de un artista o de un grupo) |

**Relaciones entre ítems (P840, P144 y P179):** por SPARQL, 50 ítems por consulta. `wbgetentities` no sabe devolver solo unas propiedades: el mismo lote ocupa 7 MB en lugar de 40 KB. Si WDQS agota su tiempo a mitad de la respuesta, ya ha enviado un 200: un JSON cortado es un error, no una lista vacía.
- **P941 (inspirado en) no se usa:** suele ser una influencia («Logan» y «El precio del poder»), y que la declaración tenga referencia no separa las buenas. Las versiones de verdad están en P144 (basado en).
- **No se exige referencia:** en P144 y P840, las declaraciones que no la tienen son igual de fiables, y en P179 solo la tiene una de cada cinco.
- **P179 a veces no es una saga,** sino el catálogo de un estudio, una lista o una franja de televisión. Ni su tipo (P31) ni su tamaño las distinguen de las buenas, así que se excluyen una a una en `discovery.relations.excluded_targets`.

**Destinos (Wikidata y Commons):**
- Alcance: estados soberanos, ciudades de más de 300.000 habitantes y capitales de provincia españolas, todos con *sitelink* `eswiki` y foto (P18).
- **WDQS** (`https://query.wikidata.org/sparql`): 60 s por consulta y 60 s de proceso por minuto y cliente. Por eso el listado se pide país a país y espera tras cada consulta lo que esta ha tardado; sin pausa llega un 429. España va primero y el resto, por población. Si una consulta falla dos veces, queda un `Log::error` con los países y hay que volver a lanzar la carga.
- **El orden de las condiciones de cada consulta es deliberado:** al cambiarlo se agotan los 60 s. El porqué está en los comentarios de `WikidataPlaceQueries`.
- **Qué es una ciudad:** en Wikidata muchas ciudades (Madrid, Valencia…) son «municipio», y de «municipio» descienden también condados, provincias y áreas metropolitanas, que no son destinos. Las clases excluidas y sus excepciones están en `WikidataPlaceQueries::scopeCondition()`. Si cambian, hay que pasar `catalog:repair-places` ([operacion.md](../infra/operacion.md) §6).
- **Duplicados:** una ciudad y su municipio con el mismo nombre, a menos de `catalog.places.duplicate_radius_km`, son el mismo lugar. Los homónimos lejanos (Fuzhou, Córdoba…) se conservan.
- **Ficha:** `wbgetentities` con `labels|descriptions|sitelinks|claims` (las propiedades de la tabla). La región de una ciudad es la división de primer nivel bajo su país, por SPARQL. Si la foto de un país es un mapa (India, Papúa Nueva Guinea…), se usa la de su capital.
- **Qué valores se guardan** de superficie, altitud, idioma, moneda, huso, gentilicio y fundación: los que no tienen fecha de fin (P582) y, de ellos, los de rango preferente. Con varios válidos se guardan todos los idiomas, monedas y husos, y el primero de los demás datos.
  - Se descarta lo que solo vale para una parte del lugar (P518), salvo en los husos, donde es lo normal en un país con varios, y en el gentilicio y la fundación, donde P518 indica otra cosa. De los husos se quita el horario de verano (P1264).
  - Superficie en km² y altitud en metros. Una unidad que no está en `WikidataPlaceProvider` se descarta.
  - La fundación se guarda como texto, porque su precisión va del día al milenio.
  - Las etiquetas del país, los idiomas, las monedas y los husos se piden juntas, hasta 50 por petición, y se cachean por QID.
- **Commons** (`https://commons.wikimedia.org/w/api.php`, con la cuota y el User-Agent de Wikimedia): `action=query&prop=imageinfo`, con `extmetadata` para la licencia y el autor. **Sin licencia no se guarda la foto.** Sin autor, solo se guarda si Commons no exige atribución; si la exige, el autor es quien subió el archivo.
- La foto se descarga de `https://commons.wikimedia.org/wiki/Special:FilePath/{archivo}?width=1280`, que redirige a `upload.wikimedia.org` y bloquea los User-Agent genéricos.
- **Lugares de interés:** de una ciudad, los que tienen P1435 o son una atracción turística (P31 directo: con sus subclases se agotan los 60 s) y tienen al menos 2 enlaces a proyectos de Wikimedia (`wikibase:sitelinks`: las Wikipedias y también Commons o Wikivoyage); de un país, los que son Patrimonio de la Humanidad. Primero los que tienen más enlaces.
  - En una ciudad se descartan los que están a más de `catalog.places.landmarks.radius_km` y los que no tienen coordenadas: Tokio administra islas a 1000 km.
  - Las fotos no se descargan. Commons da licencia, autor y miniatura de hasta 50 archivos por petición (`iiurlwidth`), y se les aplica la misma regla de licencia y autor que a la foto del destino.
  - La CDN de Wikimedia solo sirve [ciertos anchos](https://www.mediawiki.org/wiki/Common_thumbnail_sizes) (…, 500, 960, 1280…); con otro responde 400. Las miniaturas vienen de `thumb.wikimedia.org`, y un original más estrecho que el ancho pedido, de `upload.wikimedia.org`.
- **Galería y portada** (`PlacePhotoFinder`): se buscan en Commons (`generator=search`) y se enlazan; solo se descarga la portada, si cambia.
  - **Primero, las [imágenes destacadas](https://commons.wikimedia.org/wiki/Commons:Featured_pictures) de la zona** (`nearcoord:` con `incategory:`), que son las mejores. Las hay de fauna, de piezas de museo…, así que solo valen las que nombran un paisaje o un monumento (`VIEW`). Las demás búsquedas se hacen si con esas no basta.
  - **Ciudad:** `nearcoord:` (a `catalog.places.photos.city_radius_km` del centro) con `skyline` y con `monument`, alternando; después, el nombre con `skyline`. `landscape` da campos y pueblos de la provincia, y buscar solo por proximidad, detalles e interiores.
  - **País:** `nearcoord:` con un radio según su superficie, el nombre y `landscape`; después, el nombre con `landscape`. El círculo incluye a los vecinos, así que la foto tiene que estar en una categoría que termine en el nombre del país («Night in Laos» no es de China). Buscar sus monumentos da muchos menos paisajes y repite los lugares de interés.
  - **El nombre es el de su categoría de Commons** (P373, «Toledo, Spain»), porque distingue a los homónimos. Si se busca solo por el nombre, la foto tiene que estar en una categoría que termine en él («Landscapes of Palau»): con que lo nombre no basta, porque «Palau Nacional» está en Barcelona.
  - **Qué vale:** JPEG horizontal, de `min_width` píxeles o más, con licencia y autor. Van primero las que tienen distintivo de calidad (`Assessments`). No se repiten tomas de lo mismo: se nota en que los nombres se parecen o empiezan igual. Mapas, banderas, satélite, retratos, detalles, interiores y fotos antiguas se descartan por palabras del nombre y de las categorías: si se cuela algo, se amplían esas listas.
  - **La portada solo se cambia** si no es una foto del lugar o si es pequeña (`min_cover_size`) y hay otra con distintivo de calidad. De sus categorías solo cuentan las inequívocas (mapas, satélite, montajes, `paintings`): una foto buena puede estar en «Buildings with flags in Slovenia». La que se quita queda en `discarded_photos`, como las que descarta un admin, para que el refresco no la recupere.
  - El buscador responde a menudo `cirrussearch-too-busy-error`, sobre todo con `nearcoord:`. No es un fallo ni un límite nuestro: el job vuelve a la cola y repite solo la búsqueda que falta.

**NASA POWER** (sin clave), clima de los destinos:
- `GET https://power.larc.nasa.gov/api/temporal/climatology/point?parameters=T2M,PRECTOTCORR&community=AG&longitude=…&latitude=…&format=JSON`: medias de cada mes en 25 años (`header.range`, hoy de 2001 a 2025).
- Las unidades dependen de `community`. Con `AG`, `T2M` va en °C y `PRECTOTCORR` en mm **al día**, que pasamos a mm al mes (febrero, 28,25 días). Si la respuesta trae otras, no se guarda nada.
- `header.fill_value` (-999) marca un mes sin dato. Sin los 12 meses, el destino no tiene clima.
- De un país se piden las coordenadas de su capital (el primer P36), no las de su centro. Si no se conoce, no tiene clima.
- La malla es de unos 50 km: en costa y montaña, la media de la celda puede alejarse de la del lugar.

**Álbumes (Wikidata, ListenBrainz, MusicBrainz y Cover Art Archive):**
- **Listado:** los álbumes de Wikidata (P31 = Q482994 directo; los sencillos y los EP son otra clase) con P436 y artículo en Wikipedia ES, unos 26.000, ordenados por oyentes de ListenBrainz.
- **Corte de oyentes:** `catalog.albums.min_listeners`, y uno más bajo, `min_listeners_spain_latam`, si el artista es de España o Latinoamérica (P27 o P495), porque ListenBrainz infravalora lo hispano. Con 1.000 y 100 entran unos 10.250 álbumes (25-12-2026). Los países se consultan uno a uno: juntos agotan los 60 s de WDQS.
- **Ficha:** `GET https://musicbrainz.org/ws/2/release-group/{mbid}?inc=artist-credits&fmt=json`. Lo que no tiene `primary-type` `Album` no se importa. El de un identificador fusionado responde con el nuevo, y es el nuevo el que se consulta en las demás fuentes.
- **Búsqueda:** `GET https://musicbrainz.org/ws/2/release-group?query=…&fmt=json`, con sintaxis de Lucene: el texto de la persona va sin sus símbolos.
- **Oyentes:** `POST https://api.listenbrainz.org/1/popularity/release-group` con `release_group_mbids`, hasta 1.000 por petición.
- **Portada:** `https://coverartarchive.org/release-group/{mbid}/front-500` redirige a archive.org; un 404 es un álbum sin portada. Se guarda esa dirección y no la de destino, que cambia de servidor. Como es siempre la misma, una portada corregida en el origen no se vuelve a descargar.
- **Géneros:** P136, con su etiqueta en español, resumidos en los grupos de `catalog.albums.genre_groups`. Un género que no casa con ninguno no se guarda.
- **Tipo:** `secondary-types`, con este orden si hay varios: banda sonora, directo y recopilatorio; sin ninguno, estudio. Los demás (remezclas, maquetas…) quedan sin tipo.
- **El artista es un texto,** como sale en la portada: muchos son grupos y no encajan en `people`.

**Wikipedia ES:**
- Principal: `https://es.wikipedia.org/api/rest_v1/page/summary/{título}` → `extract` y `content_urls.desktop.page`.
- Respaldo (RESTBase se está deprecando): `https://es.wikipedia.org/w/api.php?action=query&prop=extracts&exintro=1&explaintext=1&redirects=1&format=json&titles={título}`.
- Encapsula los dos en `WikipediaClient`.
- En los municipios, la miniatura del resumen suele ser la **bandera**: la foto se toma de P18.

## 5. Notas de la persona en otros servicios

Qué permite cada uno para traer sus valoraciones (comprobado el 22-12-2026):

| Servicio | Conectar la cuenta | Archivo | Fuente |
|---|---|---|---|
| TMDB | Sí, con permiso oficial del usuario | – | [Autorización](https://developer.themoviedb.org/v4/docs/authentication-user) y [películas valoradas](https://developer.themoviedb.org/v4/reference/account-rated-movies) |
| IMDb | No | Sí: botón «Export» de sus valoraciones | [Ayuda de IMDb](https://help.imdb.com/article/imdb/track-movies-tv/ratings-faq/G67Y87TFYYP6TWAV) |
| Letterboxd | API solo con autorización previa | Sí: exportación con `ratings.csv` | [API](https://letterboxd.com/api-beta/) y [preguntas frecuentes](https://letterboxd.com/about/faq/) |
| Filmaffinity y Metacritic | No se ha encontrado una API oficial con las notas del usuario | No se ha encontrado una exportación oficial | – |
| IGDB y RAWG | Su API pública es solo de catálogo | No se ha encontrado una exportación oficial | [IGDB](https://api-docs.igdb.com/) y [RAWG](https://api.rawg.io/docs/) |

- Un único importador de CSV reconoce IMDb y Letterboxd y acepta cualquier otro CSV con título y nota: [dominios.md](../backend/dominios.md).
- **Prohibido** leer las páginas de otro servicio con *scrapers*, aunque el usuario dé permiso (R10).

## 6. Cobertura esperada en español

| Categoría | Populares | Cola larga |
|---|---|---|
| Películas y series (TMDB es-ES) | ~90 % | ~60 % |
| Videojuegos (Steam es + Wikipedia ES) | 92,5 %, medido con 40 novedades | 40–60 % (solo Wikipedia: < 15 %) |
| Destinos | 100 %: el alcance exige artículo en Wikipedia ES | — |
| Álbumes | 100 %: el listado exige artículo en Wikipedia ES | — |
| Libros (aplazados) | Medido en el [estudio](estudio-categoria-nueva.md) §3 | — |

Son estimaciones con unas 12 muestras, salvo lo medido (noviembre de 2026). Steam da la mayor parte de las descripciones de videojuegos y alguna llega en inglés aunque anuncie español: es una limitación conocida. El listado completo de destinos son unas 200 consultas, unos 25 minutos y unos 2.100 lugares.

Lo que no tiene descripción en español se importa igualmente, pero su `quality_score` nunca llega al umbral (`catalog.min_quality_for_discovery`), tenga imagen o atributos, así que queda fuera de la portada y de la cola.

## 7. Pendiente de verificar

- Si vuelve el anime: los términos de AniList.

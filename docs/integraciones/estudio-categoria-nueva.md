# Estudio: categoría nueva (Música, Libros o Juegos de mesa)

Consultado y medido el **25-12-2026**; todos los enlaces y las cifras son de ese día. Lo que no se pudo comprobar está en §7, y lo que se sabe solo de memoria se marca así.

**Decisiones del humano (25-12-2026):**

1. La categoría nueva es **Música**, con el álbum como título.
2. Se aceptan las **portadas sin licencia** de Cover Art Archive, con estas condiciones: tamaño reducido, «© titular de derechos» y retirada si alguien lo pide ([cumplimiento](../legal/cumplimiento.md) §2).

## 1. Resumen

| | Música | Libros | Juegos de mesa |
|---|---|---|---|
| Datos | CC0, con volcados | Sin licencia expresa; volcados mensuales | La API de BGG pide autorización |
| Portadas | Con copyright, «bajo tu responsabilidad» | Sin licencia indicada | No comprobado |
| Artículo en Wikipedia ES | 20 de 20 conocidos y **87 %** de los 1.000 más escuchados | 20 de 20 conocidos, pero entre el **20 y el 56 %** de los populares | 17 de 20 conocidos, y solo **346** juegos en total |
| Títulos con popularidad y artículo en Wikipedia ES | ~8.600–11.800 | ~1.100, como mínimo | Menos de 346 |
| Importar las notas de otros servicios | Débil | **Fuerte** (Goodreads, StoryGraph) | BGG, no comprobado |

**Recomendación: Música, con el álbum como título.** El motivo y los riesgos, en §6.

## 2. Términos, licencias y límites

### Música: MusicBrainz, Cover Art Archive y ListenBrainz

| | |
|---|---|
| Datos | Núcleo CC0: artistas, álbumes, ediciones, relaciones y enlaces. Las etiquetas, **también qué géneros tiene cada álbum**, y las notas son CC BY-NC-SA 3.0 ([licencia](https://musicbrainz.org/doc/About/Data_License), [base de datos](https://musicbrainz.org/doc/MusicBrainz_Database)) |
| Uso comercial | La API es gratis solo para uso no comercial ([API](https://musicbrainz.org/doc/MusicBrainz_API)); el comercial parte de 100 $ al mes ([planes](https://metabrainz.org/supporters/account-type)). Los volcados CC0 lo permiten y piden apoyo económico ([volcados](https://metabrainz.org/datasets/postgres-dumps)) |
| Atribución | CC0 no la exige; CC BY-NC-SA, sí |
| Límites | 1 petición por segundo y por IP. Por encima se rechazan **todas** con un 503, y también hay 503 por carga global ([límites](https://musicbrainz.org/doc/MusicBrainz_API/Rate_Limiting)) |
| Registro o clave | No. Exige un User-Agent con una URL o un correo de contacto |
| Volcados | Dos por semana, en PostgreSQL y en JSON; los JSON son CC0 ([volcados](https://metabrainz.org/datasets/postgres-dumps)) |
| **Portadas** | «All images are copyrighted by their respective copyright owners» ([coverartarchive.org](https://coverartarchive.org/)) y «Use the images at your own risk» ([documentación](https://musicbrainz.org/doc/Cover_Art_Archive)). Internet Archive, que las aloja, no garantiza sus derechos ([ayuda](https://help.archive.org/help/rights/)). Sin límite publicado ([API](https://musicbrainz.org/doc/Cover_Art_Archive/API)) |
| Popularidad | ListenBrainz publica oyentes y escuchas por álbum ([API](https://listenbrainz.readthedocs.io/en/latest/users/api/popularity.html)), sin clave en las consultas de este estudio; sus volcados son CC0 |

### Libros: Open Library y Wikidata

| | |
|---|---|
| Datos | Internet Archive no reclama derechos sobre la base de datos, pero avisa de que algunas aportaciones pueden tenerlos ([licencia](https://openlibrary.org/developers/licensing)). Wikidata es CC0 ([licencia](https://www.wikidata.org/wiki/Wikidata:Licensing)) |
| Uso comercial y como base de un servicio | Sus API «are not intended to serve as a data backend for third-party services» ni como infraestructura comercial de mucho tráfico ([API](https://openlibrary.org/developers/api)). El catálogo tendría que salir de los volcados |
| Atribución | No la exige; agradece un enlace en las portadas |
| Límites | 1 petición por segundo, o 3 con un User-Agent con correo. Prohíbe la descarga masiva y cientos de consultas libro a libro |
| Registro o clave | Sin clave; ofrece un formulario para registrar el uso |
| Volcados | Mensuales: obras ~2,9 GB, ediciones ~9,2 GB, autores ~0,5 GB, y notas y listas de lectura menos de 100 MB ([volcados](https://openlibrary.org/developers/dumps)) |
| **Portadas** | No indica ninguna licencia. No se puede recorrer la API; pide mostrarlas con un `src` a su servidor y remite a los archivos de archive.org para descargarlas en bloque ([portadas](https://openlibrary.org/dev/docs/api/covers)) |

Google Books no es alternativa: los [términos de las API de Google](https://developers.google.com/terms) prohíben crear bases de datos o copias permanentes de su contenido.

### Juegos de mesa: BoardGameGeek

- **Su API pide autorización:** una petición a la API documentada devolvió 401 y remite a `boardgamegeek.com/using_the_xml_api`. Hace falta una alta que este estudio no podía hacer.
- **Términos, uso comercial, atribución, licencia de las imágenes, límites y volcados: no comprobados.** Las páginas de la web rechazaron el acceso automático (403), y la de volcados respondió que no había acceso.
- De memoria: uso no comercial con registro y token desde 2025, logotipo «Powered by BGG» y licencia aparte para uso comercial.

## 3. Cobertura en español

### Títulos conocidos

Elegidos antes de ver los resultados, 20 por categoría. Es una muestra pequeña y de títulos famosos: mide el mejor caso.

| | Álbumes | Libros | Juegos de mesa |
|---|---|---|---|
| Artículo en Wikipedia ES | 20 | 20 | 17 |
| Descripción corta en español en Wikidata | 20 | 19 | 15 |
| Imagen | 20 en Cover Art Archive | 20 en Open Library, de la edición española | Sin fuente de portadas |
| Edición o título en español | No aplica: el álbum conserva su título | 20 | Pocas etiquetas: Wikidata da «Código secreto» y «Aventureros al tren» |
| Descripción de la propia fuente en español | No tiene | 8 (10 en inglés, 1 en sueco y 1 en alemán) | No comprobado |

La entradilla de Wikipedia ES supera los 60 caracteres que pide `quality_score` en todos los artículos medidos.

- **Álbumes:** The Dark Side of the Moon, Thriller, Nevermind, OK Computer, Abbey Road, Random Access Memories, To Pimp a Butterfly, When We All Fall Asleep, Where Do We Go?, 1989, Kind of Blue, El mal querer, Senderos de traición, La leyenda del tiempo, Mediterráneo, La ley innata, Canción animal, Pies descalzos, Un verano sin ti, El madrileño y Un día en el mundo.
- **Libros:** 1984, Orgullo y prejuicio, Harry Potter y la piedra filosofal, El nombre del viento, Dune, Los juegos del hambre, Los hombres que no amaban a las mujeres, Proyecto Hail Mary, El nombre de la rosa, El cuento de la criada, Don Quijote de la Mancha, Cien años de soledad, La sombra del viento, La casa de los espíritus, Rayuela, Nada, Patria, La catedral del mar, Reina roja y El infinito en un junco.
- **Juegos:** Catan, Carcassonne, ¡Aventureros al tren!, Pandemic, Dixit, 7 Wonders, Gloomhaven, Azul, Wingspan, Terraforming Mars, Código secreto, Splendor, Agricola, The Mind, Dobble, Virus!, Exploding Kittens, Jungle Speed, Brass: Birmingham y The Island. Sin artículo: Virus!, Brass: Birmingham y The Island.

### Títulos populares, sin elegirlos

Aquí se separan las categorías, porque sin descripción un título no llega a Descubrir ni a los destacados. La descripción puede salir del artículo de Wikipedia ES o, si no lo hay, de la descripción corta en español de Wikidata con los atributos de la ficha. Con portada, la segunda basta para que se vea, pero es una sola frase.

| Álbumes más escuchados (ListenBrainz) | Con artículo en Wikipedia ES | Con artículo o descripción de Wikidata |
|---|---|---|
| 1–200 | 195 de 200 | 196 |
| 201–400 | 178 de 200 | 183 |
| 401–600 | 179 de 200 | 190 |
| 601–800 | 166 de 200 | 179 |
| 801–1.000 | 156 de 200 | 174 |
| **Total** | **874 de 1.000** | **922** |

990 de esos 1.000 tienen portada en Cover Art Archive.

| Libros con edición española más guardados (Open Library) | Con artículo en Wikipedia ES | Con artículo o descripción de Wikidata | Edición española con portada |
|---|---|---|---|
| 1–100 | 56 de 100 | 57 | 100 |
| 401–500 | 53 de 100 | 61 | 91 |
| 901–1.000 | 40 de 100 | 48 | 90 |
| 1.901–2.000 | 21 de 100 | 35 | 84 |
| 3.201–3.300 | 20 de 100 | 39 | 80 |
| **Total** | **190 de 500** | **240** | **445** |

Las cifras de libros son un **mínimo**: el cruce usa el identificador de obra de Open Library, que tiene obras duplicadas. Entre los 44 primeros sin cruce están *Matar un ruiseñor*, *Fahrenheit 451* y *El código Da Vinci*, que sí tienen artículo, y otros clásicos como *El principito* o *Dune*. Los demás son sobre todo autoayuda y romántica juvenil reciente. Además, los títulos españoles llegan sucios: «Suave Es LA Noche», «Twisted 1. Twisted Love» o estuches de trilogías como si fueran un libro.

En juegos de mesa no hay lista de populares sin BGG. Wikidata conoce 5.524 juegos con identificador de BGG: 346 con artículo en Wikipedia ES y 325 con descripción corta en español.

## 4. Encaje en Kudos

| | Música | Libros | Juegos de mesa |
|---|---|---|---|
| Un título es | El álbum (*release group*), no cada edición. Sin sencillos | La obra, no cada edición | El juego base, sin expansiones |
| Atributos (**filtro**) | **Año**, **género**, **tipo** (estudio, directo, recopilatorio, banda sonora), artista | **Año**, **género**, **idioma original**, autor, saga, páginas | **Jugadores**, **duración**, **edad**, **mecánicas**, año, autor |
| Personas | Artista. Muchos son grupos, que no encajan en `people`: empezar con un atributo de texto | Autor. Sí encaja en `people`, con ids que no sean de TMDB | Autor, poco conocido: atributo de texto |
| Relaciones | Bandas sonoras con películas, series y videojuegos | Las mejores: 4.503 obras de Open Library en Wikidata tienen una adaptación con ficha en TMDB o IGDB | Pocas |

**Cuántos títulos sin relleno**, contando solo los que tienen artículo en Wikipedia ES:

- **Música:** 37.433 fichas de MusicBrainz tienen artículo en Wikipedia ES, y unas 26.100 son álbumes. Por oyentes en ListenBrainz: ~11.800 con 500 o más, ~8.600 con 1.000 o más y ~5.500 con 2.000 o más. Estimado con una muestra de 1 de cada 16.
- **Libros:** 3.364 obras con edición española y 100 o más lectores que las han guardado; unas 1.100 tendrían artículo (interpolado de la tabla, y es un mínimo). Partir de Wikidata da más, 7.185 obras con artículo, pero sin saber cuáles son populares.
- **Juegos de mesa:** menos de 346, y sin popularidad mientras no haya acceso a BGG.

**ListenBrainz infravalora lo español.** Su público es sobre todo internacional: *Random Access Memories* tiene 102.294 oyentes y *La ley innata*, 502. Con un corte único de 1.000 se quedarían fuera cuatro de los diez álbumes hispanos de la muestra. Hace falta un corte de 500 o uno más bajo para artistas de España y Latinoamérica.

**Qué cambiaría en el importador**

- **Música:**
  - Un proveedor nuevo que elige los candidatos en Wikidata (artículo en español e id de MusicBrainz) y los ordena por oyentes de ListenBrainz. La ficha sale de MusicBrainz a 1 petición por segundo: 11.800 álbumes son algo más de 3 horas si no falla.
  - El género sale de Wikidata (CC0), no de las etiquetas de MusicBrainz, para no arrastrar la cláusula *ShareAlike*. Lo tienen en español 933 de 992 de los más escuchados, aunque hay que agruparlo: son muy finos («proto-punk», «ópera rock»). En libros lo tienen 231 de 500, mezclado con temas.
  - La cadena de descripciones sirve tal cual, porque cada candidato trae su QID.
  - Las portadas son cuadradas y las tarjetas están pensadas para 2:3.
- **Libros:** el importador trabaja contra API, y aquí habría que procesar volcados de varios GB fuera del VPS o partir de Wikidata. También limpiar títulos, unir obras duplicadas y servir las portadas de otra forma.
- **Juegos de mesa:** nada que planificar hasta tener acceso a BGG.

## 5. De dónde importar las notas

El importador de votos lee cualquier CSV con título y nota, pero solo reconoce películas, series y videojuegos, y no tiene columna de artista o autor, necesaria para distinguir títulos iguales. Eso cambia en las tres.

| Categoría | Servicios | Estado |
|---|---|---|
| Música | Last.fm y ListenBrainz guardan escuchas, no notas de 0 a 100. Rate Your Music y Discogs sí tienen notas | La exportación de Rate Your Music es de memoria y Discogs rechazó el acceso. La [API de Last.fm](https://www.last.fm/api/tos) pide una cuenta Pro y prohíbe usar sus imágenes |
| Libros | Goodreads y StoryGraph | StoryGraph [importa desde Goodreads](https://www.thestorygraph.com/), así que Goodreads debería seguir exportando. Sus columnas (`My Rating`, de 0 a 5) son de memoria |
| Juegos de mesa | BoardGameGeek, con notas de 1 a 10 | De memoria; su API pide autorización |

## 6. Recomendación

**Música**, por tres motivos:

1. Es la única con texto en español en casi todo lo popular: el 92 % de los álbumes medidos tiene artículo o descripción de Wikidata, frente al 48 % de los libros, como mínimo. Sin descripción, un título no se ve en Descubrir.
2. Sus datos son CC0, con identificadores estables, y sus condiciones permiten usarlos como base de un servicio no comercial. Open Library dice expresamente que su API no es para eso.
3. Cabe en el importador actual y no necesita antes cambiar los ids de las personas.

**Cuándo elegir Libros:** si pesan más importar notas y relacionar títulos con sus adaptaciones. Son sus dos ventajas claras, a cambio de más trabajo y de un catálogo en el que faltarían muchas novedades populares. **Juegos de mesa** se descarta mientras no se acepten el alta y los términos de BGG.

### Riesgos

| Riesgo | Qué hacer |
|---|---|
| **Las portadas no tienen licencia.** TMDB e IGDB dan sus imágenes con unas condiciones de uso; Cover Art Archive no da ningún permiso | Aceptado con las condiciones del principio. La alternativa era una categoría sin portadas, que perdería 40 puntos de `quality_score` y mucho atractivo |
| Importar notas es difícil | Aceptarlo: los votos saldrán de Descubrir y del onboarding |
| La API de MusicBrainz responde 503 a menudo: 15 de 20 búsquedas al primer intento, con un User-Agent sin contacto. Con esperas de hasta 45 segundos respondieron 17 de 20 | User-Agent con contacto, reintentos espaciados y, si no basta, los volcados JSON |
| Popularidad sesgada hacia lo internacional | El corte más bajo para lo hispano de §4 |
| Si Kudos pasa a ser comercial | Plan de pago de MetaBrainz o solo volcados CC0, y revisar las portadas |

### Issues de la implementación

1. **Decisión sobre las portadas** (tomada) y comprobaciones pendientes de §7 que afecten a Música.
2. **Fuente:** clientes de MusicBrainz, Cover Art Archive y ListenBrainz con sus límites, y proveedor de álbumes con tests sin red.
3. **Categoría:** alta con sus atributos y filtros, icono, portada cuadrada en tarjetas y ficha, y atribuciones.
4. **Carga inicial:** corte de popularidad, revisión de una muestra en español y novedades periódicas.
5. **Resto de la web:** Explorar, Descubrir, ranking, ADN, estadísticas, onboarding, propuestas y «Cómo funciona».
6. **Importar notas:** columna de artista y emparejamiento por título y artista.
7. **Relaciones:** bandas sonoras con películas, series y videojuegos.

Las páginas de artista quedan para después: necesitan que `people` admita grupos e ids que no sean de TMDB.

## 7. No comprobado

- **BoardGameGeek:** sus términos, lo demás indicado en §2 y su cobertura en español.
- **Causa de los 503 de MusicBrainz:** si fue la carga o el User-Agent sin contacto. Los tres álbumes que no respondió (Thriller, Abbey Road y La ley innata) se midieron con Wikidata, Cover Art Archive y ListenBrainz.
- **Términos de uso completos de archive.org:** la página no se pudo leer sin JavaScript.
- **Exportaciones de Goodreads, Rate Your Music, Discogs y BGG:** ni el formato ni si siguen disponibles.

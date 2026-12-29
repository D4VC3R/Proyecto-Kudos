<?php

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\MusicBrainzAlbumProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;

$genericUserAgent = 'KudosBot/1.0 (+https://kudos.dcerdan.es)';

return [
    // Calidad de la ficha. Los ítems con quality_score por debajo de este umbral (0–100)
    // no salen en la cola de votación ni en los destacados (GET /api/items?discoverable=1).
    'min_quality_for_discovery' => 40,

    // Fragmentos de texto (sin distinguir mayúsculas) que delatan una descripción de plantilla:
    // una descripción que contenga alguno no suma puntos de calidad.
    'template_description_patterns' => ['Item importado', 'importado desde'],

    // Slugs que no puede usar una categoría porque coinciden con una ruta de primer nivel del frontend.
    // Se comparan sin distinguir mayúsculas (React Router tampoco las distingue).
    // Al añadir una ruta de primer nivel en Frontend/src/routes/routes.jsx, añádela aquí.
    'reserved_slugs' => [
        'buscar', 'ranking', 'admin', 'profile', 'my-proposals', 'forbidden', '404', 'onboarding',
        'login', 'register', 'verify-email', 'forgot-password', 'password-reset', 'privacidad', 'aviso-legal', 'mis-listas', 'u', 'descubrir',
        'wishlist', 'listas', 'comparar', 'importar', 'almas-gemelas', 'conexiones', 'mensajes', 'siguiendo',
        'persona', 'tus-kudos', 'gente', 'como-funciona',
    ],

    // Las variables de entorno van vacías en los .env*.example (R9) y env() devuelve '' si existen vacías:
    // por eso se usa "?:" en lugar del segundo argumento de env().

    // User-Agent identificativo de todas las peticiones a fuentes externas (fuentes-externas §1.3).
    // Sin él, Wikimedia baja a 10 peticiones por minuto. En producción, con un correo de contacto real.
    'user_agent' => env('CATALOG_USER_AGENT') ?: $genericUserAgent,

    // Sin el correo de contacto que puede llevar el anterior, para las fuentes que no lo piden (NASA POWER).
    'generic_user_agent' => $genericUserAgent,

    // Máximo de ítems nuevos por categoría en cada catalog:fetch-new (50 en local, 300 en producción). Los que ya existen no cuentan.
    'import_limit' => (int) (env('CATALOG_IMPORT_LIMIT') ?: 50),

    // catalog:refresh vuelve a pedir los ítems sincronizados hace más de estos días.
    'refresh_older_than_days' => 150,

    // Ítems que encola cada catalog:refresh. fetch-new solo trae ítems nuevos (hasta ~600 de TMDB y ~300 juegos al día
    // hasta agotar sus listados), y todos cumplen 150 días en la misma ventana de unos 30 antes de los 180 de TMDB:
    // el pico llega a ~900 refrescos al día. A largo plazo (~26.000 ítems) bastan unos 170. El resto del lote es para los
    // títulos que crean las importaciones de valoraciones (hasta kudos.imports.max_new_items cada una): aun en el pico,
    // unas 66 importaciones completas cada 30 días.
    'refresh_batch' => (int) (env('CATALOG_REFRESH_BATCH') ?: 2000),

    // Personas (dirección, creación y reparto).
    'people' => [
        // Títulos del catálogo que hacen falta para tener ficha propia.
        'min_titles' => 2,
        // Fichas que encola cada catalog:sync-people: a 20 peticiones/s caben de sobra antes de catalog:refresh.
        'batch' => 2000,
    ],

    // «Dónde verla» (plataformas de películas y series). Cambia mucho antes que el resto de la ficha, así que se
    // actualiza aparte.
    'watch_providers' => [
        'refresh_days' => 7,
        // Títulos que encola cada catalog:sync-watch-providers, uno por petición: en 7 días caben 35.000, por encima de
        // los ~26.000 ítems del catálogo a largo plazo, y a 20 peticiones/s son unos 4 minutos de la cuota de TMDB.
        'batch' => 5000,
    ],

    // Clima de los destinos: son medias de 25 años, así que cada uno se pide una sola vez.
    'climate' => [
        // Destinos que encola cada catalog:sync-climate: a uno cada 2 s, unos 17 minutos del worker, y en 5 días caben los
        // ~2.100 destinos.
        'batch' => 500,
    ],

    // Términos de TMDB: nada de TMDB se guarda más de 6 meses sin refrescar (catalog:purge-stale).
    'tmdb_max_age_days' => 180,

    // Cliente HTTP común (macro Http::catalog(), App\Providers\CatalogServiceProvider).
    'http' => [
        'timeout_seconds' => 10,
        // Intentos en total (el primero incluido); solo se reintenta ante 429, 5xx o fallo de conexión.
        'retry_times' => 3,
        // Espera antes del reintento N: N × este valor (500 ms, 1000 ms…).
        'retry_sleep_ms' => 500,
        // Tope (s) de la espera que pide un Retry-After (429/503): se respeta, pero sin bloquear un job más de esto.
        'retry_after_max_seconds' => 10,
        // Espera máxima (s) al RateLimiter de un proveedor antes de rendirse con una RuntimeException.
        // null = sin límite (jobs y comandos esperan lo que haga falta); bajo demanda la sustituye
        // on_demand.max_throttle_wait_seconds durante la petición.
        'max_throttle_wait_seconds' => null,
    ],

    // Proveedor de cada categoría (CatalogProviderRegistry), en app/Catalog/Providers.
    'categories' => [
        'peliculas' => ['provider' => TmdbMovieProvider::class],
        'series' => ['provider' => TmdbTvProvider::class],
        'videojuegos' => ['provider' => IgdbGameProvider::class],
        // Lista cerrada (estados soberanos, ciudades de más de places.min_city_population habitantes y capitales
        // de provincia españolas) que se carga a mano con catalog:fetch-new --category=destinos.
        // - manual_fetch_new: catalog:fetch-new --all (el programado) la omite, y con --category el listado (una consulta
        //   SPARQL por país, varios minutos) se hace en el proceso del comando y no en el worker, donde el job corta a los 170 s.
        // - on_demand: sin búsqueda ni importación bajo demanda en /buscar (responden 422).
        // - refresh_older_than_days: refresco trimestral (Wikidata no pone límite de antigüedad, a diferencia de TMDB).
        'destinos' => [
            'provider' => WikidataPlaceProvider::class,
            'manual_fetch_new' => true,
            'on_demand' => false,
            'refresh_older_than_days' => 90,
        ],
        // manual_fetch_new: el listado (varias consultas SPARQL y los oyentes de unos 26.000 álbumes) tarda más de los
        // 170 s del job.
        'musica' => ['provider' => MusicBrainzAlbumProvider::class, 'manual_fetch_new' => true],
    ],

    'providers' => [
        // Token v4 (Bearer); lo da de alta el humano. Límite propio por debajo de los ~40/s de TMDB.
        'tmdb' => [
            'token' => env('TMDB_API_TOKEN') ?: null,
            'rate_per_second' => 20,
            // Días que se cachean las listas de géneros en español (/genre/{movie|tv}/list).
            'genres_cache_days' => 7,
        ],
        // IGDB: token de aplicación de Twitch (client_credentials); lo da de alta el humano.
        // El límite publicado es 4 peticiones/s; la ventana del RateLimiter es fija, así que se usa 3 para no pasarse.
        'igdb' => [
            'client_id' => env('IGDB_CLIENT_ID') ?: null,
            'client_secret' => env('IGDB_CLIENT_SECRET') ?: null,
            'rate_per_second' => 3,
        ],
        // Steam Store appdetails (sin clave): solo la descripción corta. Límite conocido: ~200 cada 5 min
        // por IP; 1 petición cada 2 s (150 cada 5 min) para quedar por debajo.
        'steam' => [
            'max_requests' => 1,
            'per_seconds' => 2,
        ],
        // NASA POWER (sin clave): no publica su límite y avisa con un 429, así que se va despacio.
        'nasa_power' => [
            'max_requests' => 1,
            'per_seconds' => 2,
            // Destinos seguidos sin respuesta (429, 5xx o fallo de conexión, ya con sus reintentos) que pausan las consultas.
            'max_consecutive_failures' => 3,
            // Se cuenta desde el primero de esos fallos.
            'pause_seconds' => 3600,
        ],
        // MusicBrainz corta a quien pasa de 1 petición/s de media. La ventana del RateLimiter va por segundos enteros: con
        // una de 1 s, dos peticiones pueden salir casi juntas.
        'musicbrainz' => [
            'max_requests' => 1,
            'per_seconds' => 2,
        ],
        // ListenBrainz admite 30 peticiones cada 10 s.
        'listenbrainz' => ['rate_per_second' => 2],
        // Cover Art Archive no publica su límite: se va despacio, con la comprobación de la portada y su descarga juntas.
        'cover_art_archive' => ['rate_per_second' => 1],
        // Una sola cuota para Wikidata, Wikipedia, Commons y las descargas de sus fotos (200/min con User-Agent en Wikipedia).
        'wikimedia' => [
            'rate_per_minute' => 150,
            // Una consulta SPARQL puede tardar hasta 60 s en el servidor de Wikidata.
            'sparql_timeout_seconds' => 60,
            // Días que el DescriptionResolver cachea las respuestas de Wikidata (por QID) y de Wikipedia (por título).
            'cache_days' => 7,
        ],
    ],

    // Destinos (WikidataPlaceProvider).
    'places' => [
        // Ciudades que entran en la carga inicial: más de estos habitantes (P1082). Los estados soberanos y las
        // capitales de provincia españolas entran siempre.
        'min_city_population' => 300000,
        // Ancho de la foto de Commons (Special:FilePath/{archivo}?width=).
        'image_width' => 1280,
        // Dos candidatos del mismo país y con el mismo nombre a menos de estos kilómetros son el mismo lugar
        // (una ciudad y su municipio se listan como dos ítems de Wikidata); más lejos son homónimos distintos.
        'duplicate_radius_km' => 25,
        // Lugares de interés de la ficha: monumentos de una ciudad o lugares Patrimonio de la Humanidad de un país.
        'landmarks' => [
            'max' => 12,
            // Distancia máxima a la ciudad.
            'radius_km' => 100,
            // La CDN de Wikimedia solo sirve los anchos de https://www.mediawiki.org/wiki/Common_thumbnail_sizes
            // (…, 500, 960, 1280…); con cualquier otro responde 400.
            'image_width' => 960,
            // Por debajo de sparql_timeout_seconds: con sus reintentos tiene que caber en los 120 s de
            // ImportCatalogItemJob, para que un WDQS lento no impida guardar el destino.
            'timeout_seconds' => 20,
        ],
        // Galería y portadas malas (PlacePhotoFinder, SyncPlacePhotosJob).
        'photos' => [
            // Fotos de la galería, sin contar la portada.
            'max' => 5,
            // Si con este tope no se llega a 'max', se completa con más del mismo autor.
            'max_per_author' => 2,
            // Distancia de una foto al centro de la ciudad. En un país depende de su superficie.
            'city_radius_km' => 10,
            // Píxeles del original y proporción entre ancho y alto.
            'min_width' => 1600,
            'min_ratio' => 1.2,
            'max_ratio' => 2.4,
            // Una portada con el lado mayor por debajo de estos píxeles se cambia si hay una foto con distintivo de calidad.
            'min_cover_size' => 1000,
            // Las fotos se enlazan: de vez en cuando se vuelven a buscar, porque en Commons se borran y se renombran.
            'refresh_days' => 180,
            // Destinos que encola cada catalog:sync-place-photos: a uno cada 30 s, unas 4 horas.
            'batch' => 500,
        ],
    ],

    // Álbumes (MusicBrainzAlbumProvider).
    'albums' => [
        // Oyentes de ListenBrainz que hacen falta para entrar en el listado. Su público es sobre todo anglosajón: con el mismo
        // corte para todos se quedan fuera álbumes muy conocidos de España y Latinoamérica (La ley innata tiene unos 500).
        'min_listeners' => 1000,
        'min_listeners_spain_latam' => 100,
        // Grupos en los que se resumen los géneros de Wikidata, que son cientos: un álbum entra en todos los que casan
        // con la etiqueta en español de alguno de sus géneros (expresión regular, palabras completas y sin distinguir
        // mayúsculas). Un género que no casa con ninguno no se guarda.
        'genre_groups' => [
            'Rock' => 'rock|rockabilly|krautrock|(post-)?grunge|(post-)?britpop|shoegaz\w*|new wave|neopsicodelia|psychobilly|música psicodélica|escena de canterbury',
            'Pop' => 'pop|\w+pop|new wave|adult contemporary|música ligera',
            'Metal' => 'metal|metalcore|deathcore|grindcore|mathcore|djent|crossover thrash|neue deutsche härte',
            'Punk' => 'punk|post-hardcore|hardcore melódico|emo|screamo',
            'Hip hop' => 'hip[- ]hop|rap|rapcore|rapear|trap|drill(?! and)|crunk|horrorcore|g-funk|dirty south',
            'Electrónica' => 'electr[óo]nic[ao]?|electro|electropop|synth pop|house|techno|trance|ambient|trip hop|downtempo|dubstep|big beat|breakbeat|drum and bass|\w*dance|música de baile|dark ?wave|música industrial|folktrónica|electroclash|hi-nrg|chill out',
            'R&B y soul' => 'r&b|rhythm and blues|soul|new jack swing|góspel|doo wop|sonido filadelfia',
            'Funk y disco' => '(?<!g-)funk|(euro)?disco',
            'Jazz' => 'jazz|(?<!jack )(?<!electro )swing|bebop|hard bop|post-bop|big band',
            'Blues' => '(?<!rhythm and )blues',
            'Country' => 'country|americana|bluegrass',
            'Folk' => 'folk|neofolk|música (folclórica|tradicional|celta)',
            'Reggae y ska' => 'reggae|ska|dub|dancehall|raggamuffin',
            'Latina' => 'latin[ao]|américa latina|salsa|bachata|merengue|cumbia|vallenato|ranchera|mariachi|música (norteña|texana|tropical|regional mexicana|popular brasileña)|banda sinaloense|bolero|tango|bossa nova|samba|rumba (cubana|de salón)|guaracha|grupero|candombe|alterlatino|tropicalismo',
            'Reguetón' => 'reguetón|música urbana',
            'Flamenco' => 'flamenco|copla|rumba (flamenca|catalana)',
            'Canción de autor' => 'canción de (autor|protesta)|chanson|trova|nueva canción',
            'Clásica' => 'música (clásica|académica|minimalista|barroca|del romanticismo)|ópera(?! rock)|canto gregoriano',
        ],
    ],

    // Importación bajo demanda desde /buscar (pipeline-catalogo §7). La petición del usuario
    // espera a la fuente externa, así que el timeout es corto y no hay reintentos.
    'on_demand' => [
        // Peticiones por minuto y usuario (RateLimiter 'catalog-search' y 'catalog-import', AppServiceProvider).
        'search_per_minute' => 10,
        'import_per_minute' => 5,
        // Minutos que se cachea cada búsqueda por (categoría, texto).
        'search_cache_minutes' => 10,
        // Sustituyen a http.timeout_seconds y http.retry_times durante la petición (1 = un solo intento).
        'timeout_seconds' => 5,
        'retry_times' => 1,
        // Sustituye a http.max_throttle_wait_seconds durante la petición: si la ventana del proveedor está
        // agotada (p. ej. por una carga del worker), se responde 503 en vez de bloquear un proceso de PHP-FPM.
        'max_throttle_wait_seconds' => 5,
        // Segundos que se espera a otra importación simultánea del mismo título antes de responder 503.
        'lock_wait_seconds' => 10,
    ],

    // Géneros de IGDB en español (IgdbGameProvider). IGDB solo los da en inglés; un género que no
    // esté aquí conserva su nombre original.
    'genre_translations' => [
        'igdb' => [
            'Adventure' => 'Aventura',
            'Arcade' => 'Arcade',
            'Card & Board Game' => 'Cartas y tablero',
            'Fighting' => 'Lucha',
            "Hack and slash/Beat 'em up" => "Hack and slash / Beat 'em up",
            'Indie' => 'Indie',
            'MOBA' => 'MOBA',
            'Music' => 'Música',
            'Pinball' => 'Pinball',
            'Platform' => 'Plataformas',
            'Point-and-click' => 'Aventura gráfica',
            'Puzzle' => 'Puzle',
            'Quiz/Trivia' => 'Preguntas y respuestas',
            'Racing' => 'Carreras',
            'Real Time Strategy (RTS)' => 'Estrategia en tiempo real',
            'Role-playing (RPG)' => 'Rol',
            'Shooter' => 'Disparos',
            'Simulator' => 'Simulación',
            'Sport' => 'Deportes',
            'Strategy' => 'Estrategia',
            'Tactical' => 'Táctica',
            'Turn-based strategy (TBS)' => 'Estrategia por turnos',
            'Visual Novel' => 'Novela visual',
        ],
    ],

    // Plataformas de IGDB en español. Casi todas son nombres propios y se quedan como están.
    'platform_translations' => [
        'igdb' => [
            'PC (Microsoft Windows)' => 'PC',
            'Web browser' => 'Navegador web',
            'Arcade' => 'Recreativa',
            'Legacy Mobile Device' => 'Móvil antiguo',
        ],
    ],
];

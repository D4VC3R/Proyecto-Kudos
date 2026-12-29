<?php

// Entero positivo de una variable de entorno. Un valor vacío, no entero o menor que 1 vale lo que $default: con
// (int) "seis" el límite sería 0 y sus rutas responderían siempre 429.
$positiveInt = fn (string $name, int $default): int => filter_var(env($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: $default;

return [
    // Kudos de cada acción. Cada recompensa se da una sola vez (action_key de kudos_transactions).
    'rewards' => [
        'proposal_accepted' => 1000,
        // Se suma a voting.reward si el título estaba en la wishlist.
        'wishlist_rated' => 5,
        'first_rating_in_category' => 50,
        // Valoraciones que hay que reunir => kudos.
        'rating_milestones' => [
            10 => 50,
            50 => 100,
            100 => 200,
            250 => 400,
            500 => 800,
            1000 => 1500,
        ],
        'review' => 20,
        'first_import' => 200,
        'profile_completed' => 100,
        // Solo las max_lists primeras listas públicas que llegan a min_items títulos.
        'list_published' => ['amount' => 50, 'min_items' => 5, 'max_lists' => 5],
        'list_liked' => 5,
        // Para cada una de las dos personas.
        'connection' => 25,
        // Por día de racha; a partir del último, se repite.
        'daily_login_streak' => [
            1 => ['base' => 10,  'bonus_chance' => 50,  'bonus_multiplier' => 2],
            2 => ['base' => 25,  'bonus_chance' => 45, 'bonus_multiplier' => 2],
            3 => ['base' => 50,  'bonus_chance' => 40, 'bonus_multiplier' => 2],
            4 => ['base' => 100, 'bonus_chance' => 35, 'bonus_multiplier' => 3],
            5 => ['base' => 200, 'bonus_chance' => 30, 'bonus_multiplier' => 5],
        ],
    ],

    // Recompensa por votar un ítem por primera vez. Valores bajos a propósito: los kudos no deben
    // premiar el voto masivo, sino valorar lo que de verdad se conoce. No hay tope de kudos al día:
    // per_minute limita el ritmo al que se puede votar.
    'voting' => [
        'reward' => 2,
        'per_minute' => 60,
    ],

    // Movimientos de cada página de «Tus kudos» (GET /api/profile/kudos).
    'movements_per_page' => 20,

    // Niveles, de menor a mayor: nombre => total de kudos desde el que se tiene. El primero empieza en 0.
    'levels' => [
        'Espectador' => 0,
        'Aficionado' => 500,
        'Entendido' => 2500,
        'Crítico' => 10000,
        'Leyenda' => 50000,
    ],

    // Insignias, en el orden en el que se enseñan. Las claves son las constantes de UserBadge y se guardan en
    // user_badges: no se quitan ni se renombran. Se ganan al llegar a `goal`; tras bajar uno, hay que pasar
    // kudos:award-badges.
    'badges' => [
        // `goal` es por categoría: el progreso se cuenta sobre goal × categorías activas.
        'all_rounder' => ['name' => 'Todoterreno', 'description' => 'Valora :goal títulos de cada categoría.', 'goal' => 10],
        'globetrotter' => ['name' => 'Trotamundos', 'description' => 'Valora :goal destinos.', 'goal' => 25],
        'fine_pen' => ['name' => 'Pluma fina', 'description' => 'Escribe :goal reseñas.', 'goal' => 10],
        'curator' => ['name' => 'Comisario', 'description' => 'Consigue :goal «me gusta» en una de tus listas.', 'goal' => 10],
        'treasure_hunter' => ['name' => 'Cazatesoros', 'description' => 'Consigue que se acepten :goal de tus propuestas.', 'goal' => 3],
        'promise_kept' => ['name' => 'Promesa cumplida', 'description' => 'Valora :goal títulos que tenías en tu wishlist.', 'goal' => 20],
        'soulmate' => ['name' => 'Alma gemela', 'description' => 'Conecta con alguien por primera vez.', 'goal' => 1],
        'constant' => ['name' => 'Constante', 'description' => 'Entra :goal días seguidos.', 'goal' => 30],
    ],

    // Ranking bayesiano: bayes = (v·R + m·C) / (v + m) si v > 0; 0 si v = 0.
    // v = vote_count, R = vote_avg, C = media de los votos de la categoría (cacheada 1 h en category-rating-mean:{id}).
    'ranking' => [
        // m: votos "virtuales" con la media de la categoría que se suman a cada ítem.
        // Cuanto mayor es, más votos necesita un ítem para separarse de la media de su categoría.
        'bayes_min_votes' => 5,
        // C (0–100) que se usa cuando la categoría todavía no tiene ningún voto.
        'category_mean_fallback' => 50,
    ],

    // Curiosidades del ranking (GET /api/users/ranking/curiosities y /api/categories/{slug}/ranking/curiosities).
    'curiosities' => [
        // Lo que pueden tardar en reflejar un voto.
        'cache_minutes' => 15,
        // Notas que necesita una persona para que cuente su media.
        'user_average_min_ratings' => 20,
        // Votos de este mes que necesita un título para ser el mejor o el peor valorado.
        'month_average_min_votes' => 5,
        // Votos que necesita un título para ser el que más divide.
        'divisive_min_votes' => 10,
    ],

    // Métricas de uso (comando kudos:metrics; producto/vision.md §4).
    'metrics' => [
        // Valoraciones (votos de tipo 'vote') que necesita un ítem para contar como "bien valorado".
        'min_ratings' => 5,
    ],

    // Reportes de contenido (DSA): máximo de reportes por usuario y hora.
    'reports' => [
        'per_hour' => 10,
    ],

    // Chat entre conexiones: envíos por usuario, tamaño de las páginas y plazos de conservación. Los plazos están en
    // /privacidad: no se cambian sin cambiar antes ese texto.
    'chat' => [
        'per_minute' => 20,
        'per_day' => 500,
        'conversations_per_page' => 20,
        'messages_per_page' => 50,
        'closed_retention_days' => 30,
        'reported_copy_months' => 12,
    ],

    // Avisos push en los dispositivos. Sin las dos claves VAPID no se ofrecen ni se envían (docs/infra/produccion.md §3).
    // hosts: servicios push de Chrome, Firefox, Safari y Edge, los únicos a los que se envía.
    // message_delay_seconds: lo que se espera antes de avisar de un mensaje, por si se está leyendo la conversación.
    // message_quiet_minutes: un mensaje no avisa si hay otro sin leer de la misma persona en los minutos anteriores.
    'push' => [
        'vapid' => [
            'public_key' => env('VAPID_PUBLIC_KEY') ?: null,
            'private_key' => env('VAPID_PRIVATE_KEY') ?: null,
        ],
        'hosts' => [
            'fcm.googleapis.com',
            '*.push.services.mozilla.com',
            '*.push.apple.com',
            '*.notify.windows.com',
        ],
        'max_devices' => 10,
        'per_minute' => 10,
        // Lo que guarda el servicio push un aviso si el dispositivo está apagado.
        'ttl_seconds' => 86400,
        'timeout_seconds' => 10,
        'message_delay_seconds' => 15,
        'message_quiet_minutes' => 10,
    ],

    // Listas de usuario: máximo de listas vivas por usuario (sin contar editoriales ni borradas)
    // y de ítems por lista (este también vale para las listas editoriales).
    // preview_items: entradas que trae cada lista en los índices (Mis listas, perfil público) para el collage de su
    // tarjeta; el frontend pinta 4.
    // liked_per_page: listas por página en las que le gustan a alguien.
    'lists' => [
        'max_per_user' => 50,
        'max_items' => 100,
        'preview_items' => 4,
        'liked_per_page' => 24,
    ],

    // Perfil público (GET /api/users/{username}).
    // reserved_usernames: nombres que nadie puede elegir, además de config('catalog.reserved_slugs'), para no suplantar
    // a la plataforma ni al equipo. Se comparan sin distinguir mayúsculas.
    // top_per_category: ítems mejor valorados por categoría; lists_limit y reviews_limit: cuántas listas públicas y
    // reseñas recientes se muestran (las más recientes primero).
    'profiles' => [
        'reserved_usernames' => [
            'admin', 'administrador', 'administrator', 'api', 'kudos', 'root', 'soporte', 'support', 'moderador',
            'moderator', 'mod', 'staff', 'equipo', 'team', 'sistema', 'system', 'null', 'undefined', 'anonimo',
            'anonymous', 'user', 'users', 'usuario', 'usuarios', 'perfil', 'ajustes', 'settings', 'ayuda', 'help',
            'legal', 'contacto', 'contact', 'notificaciones', 'notifications', 'lists', 'reports', 'reportes',
        ],
        'top_per_category' => 5,
        'lists_limit' => 20,
        'reviews_limit' => 10,
    ],

    // Seguir perfiles públicos: máximo de personas que sigue cada usuario, tamaño de las páginas de seguidores y de actividad
    // (GET /api/activity) y personas afines que se proponen cuando no hay actividad.
    'follows' => [
        'max_following' => 1000,
        'followers_per_page' => 24,
        'activity_per_page' => 20,
        'suggestions' => 6,
    ],

    // Correo de contacto legal (aviso legal, DSA): es la vía de reclamación que reciben los autores
    // cuando se oculta o borra su contenido. Vacío = la notificación no incluye la vía de reclamación.
    'legal' => [
        'contact_email' => env('LEGAL_CONTACT_EMAIL') ?: null,
    ],

    // Aviso de estreno de la wishlist (comando wishlist:notify-releases). Si falta la marca de la
    // última ejecución en la caché (primera ejecución o desalojo de Redis), se revisan los estrenos de los
    // últimos N días. No duplica avisos: antes de enviar comprueba si el usuario ya tiene el de ese ítem.
    'wishlist' => [
        'release_lookback_days' => 7,
    ],

    // Conservación de las notificaciones dentro de la app (comando notifications:prune, a diario), en días
    // desde que se crearon. El aviso de contenido retirado u ocultado es la exposición de motivos de la DSA:
    // se guarda 12 meses, leído o no, por encima de los 6 meses que tiene el autor para reclamar (art. 20).
    // Ningún plazo baja de wishlist.release_lookback_days: el aviso de estreno busca en esta tabla si ya avisó.
    'notifications' => [
        'read_retention_days' => 90,
        'unread_retention_days' => 180,
        'content_removed_retention_days' => 365,
    ],

    // Borrado de cuenta, exportación de datos y código de recuperación: peticiones por usuario y minuto a
    // DELETE /api/profile, GET /api/profile/export y POST /api/profile/recovery-code (comparten el límite). Frena los
    // intentos de adivinar la contraseña.
    'account' => [
        'per_minute' => 5,
    ],

    // Edición del perfil y envío y edición de propuestas: peticiones por usuario y minuto a PUT /api/profile,
    // POST /api/proposals y PUT /api/proposals/{id} (comparten el límite). Todas pueden traer una imagen que se procesa
    // durante la petición, y el perfil, la contraseña actual.
    'image_uploads' => [
        'per_minute' => 10,
    ],

    // Registro, login y recuperación de la cuenta: peticiones por IP y minuto a POST /api/register, /api/login y
    // /api/recover (comparten el límite, y cuenta también los logins correctos). Frena probar contraseñas contra
    // muchas cuentas.
    // Se puede subir sin desplegar código (KUDOS_AUTH_PER_MINUTE) si muchos usuarios comparten IP, como en un aula.
    'auth' => [
        'per_minute' => $positiveInt('KUDOS_AUTH_PER_MINUTE', 6),
        // Cuentas nuevas por IP y día (solo cuentan los registros completados). Sin correo que confirmar, es el
        // freno a las altas masivas. Se sube con KUDOS_REGISTRATIONS_PER_DAY.
        'registrations_per_day' => $positiveInt('KUDOS_REGISTRATIONS_PER_DAY', 20),
        // Intentos por cuenta y hora de recuperarla con su código (POST /api/recover), desde cualquier IP.
        'recoveries_per_hour' => 5,
    ],

    // Importación de valoraciones de otros servicios (POST /api/imports). El tamaño vale también para el ratings.csv
    // del ZIP ya descomprimido. max_new_items son los títulos que faltan en Kudos y crea cada importación: cada uno
    // gasta varias peticiones a las fuentes y suma al refresco del catálogo (catalog.refresh_batch).
    'imports' => [
        'max_file_kb' => 5120,
        'max_rows' => 10000,
        'max_new_items' => 500,
        'per_day' => 5,
        // Días que se guardan las filas de una importación que no se confirma ni se cancela.
        'retention_days' => 7,
    ],

    // GET /api/health: minutos que puede esperar el job listo más viejo de cada cola antes de dar la API por
    // enferma (503). El worker atiende siempre antes 'default'; en 'catalog' son normales horas de cola tras las
    // importaciones nocturnas. Los mismos valores que JOB_MAX_AGE_*_MIN de deploy/monitor.sh.
    'health' => [
        'queue_max_age_minutes' => [
            'default' => 15,
            'catalog' => 720,
        ],
    ],

    // Credenciales del administrador que crea UserSeeder. Se leen aquí (y no con env() en el seeder)
    // porque con la configuración cacheada env() devuelve null fuera de config/.
    'seed_admin' => [
        // En minúsculas, como todos los nombres de usuario.
        'username' => strtolower(env('SEED_ADMIN_NAME') ?: 'kudosadmin'),
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],
];

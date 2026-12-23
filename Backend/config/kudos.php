<?php

return [
    'rewards' => [
        'proposal_accepted' => 1000,
        'daily_login_streak' => [
            1 => ['base' => 10,  'bonus_chance' => 50,  'bonus_multiplier' => 2],
            2 => ['base' => 25,  'bonus_chance' => 45, 'bonus_multiplier' => 2],
            3 => ['base' => 50,  'bonus_chance' => 40, 'bonus_multiplier' => 2],
            4 => ['base' => 100, 'bonus_chance' => 35, 'bonus_multiplier' => 3],
            5 => ['base' => 200, 'bonus_chance' => 30, 'bonus_multiplier' => 5],
        ],
    ],

    // Recompensa por votar un ítem por primera vez. Valores bajos a propósito: los kudos no deben
    // premiar el voto masivo, sino valorar lo que de verdad se conoce. Hasta 'threshold' votos al día se
    // da 'reward'; por encima, 'new_reward'; a partir del voto daily_cap + 1 el voto ya no da kudos.
    // Con threshold = daily_cap (20 y 20) el tramo de 'new_reward' no se alcanza: el voto 21 supera el tope.
    'voting' => [
        'reward' => 2,
        'diminishing_returns' => [
            'threshold' => 20,
            'new_reward' => 1,
        ],
        'daily_cap' => 20,
    ],

    // Ranking bayesiano: bayes = (v·R + m·C) / (v + m) si v > 0; 0 si v = 0.
    // v = vote_count, R = vote_avg, C = media de los votos de la categoría (cacheada 1 h en category-mean:{id}).
    'ranking' => [
        // m: votos "virtuales" con la media de la categoría que se suman a cada ítem.
        // Cuanto mayor es, más votos necesita un ítem para separarse de la media de su categoría.
        'bayes_min_votes' => 5,
        // C (0–100) que se usa cuando la categoría todavía no tiene ningún voto.
        'category_mean_fallback' => 50,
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

    // Listas de usuario: máximo de listas vivas por usuario (sin contar editoriales ni borradas)
    // y de ítems por lista (este también vale para las listas editoriales).
    // preview_items: entradas que trae cada lista en los índices (Mis listas, perfil público) para el collage de su
    // tarjeta; el frontend pinta 4.
    'lists' => [
        'max_per_user' => 50,
        'max_items' => 100,
        'preview_items' => 4,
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

    // Edición del perfil y envío de propuestas: peticiones por usuario y minuto a PUT /api/profile y
    // POST /api/proposals (comparten el límite). Las dos pueden traer una imagen que se procesa durante la petición, y
    // el perfil, la contraseña actual.
    'image_uploads' => [
        'per_minute' => 10,
    ],

    // Registro, login y recuperación de la cuenta: peticiones por IP y minuto a POST /api/register, /api/login y
    // /api/recover (comparten el límite, y cuenta también los logins correctos). Frena probar contraseñas contra
    // muchas cuentas.
    // Se puede subir sin desplegar código (KUDOS_AUTH_PER_MINUTE) si muchos usuarios comparten IP, como en un aula.
    // Un valor vacío, no entero o menor que 1 vale 6: con (int) "seis" daría 0 y todas esas rutas responderían siempre 429.
    'auth' => [
        'per_minute' => filter_var(env('KUDOS_AUTH_PER_MINUTE'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 6,
        // Cuentas nuevas por IP y día (solo cuentan los registros completados). Sin correo que confirmar, es el
        // freno a las altas masivas. Se sube con KUDOS_REGISTRATIONS_PER_DAY; un valor no válido vale 20.
        'registrations_per_day' => filter_var(env('KUDOS_REGISTRATIONS_PER_DAY'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 20,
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

    'rules' => [
        'daily_login_streak_cap' => 5,
    ],

    'reasons' => [
        'vote_first_time_item' => 'vote_first_time_item',
        'proposal_accepted' => 'proposal_accepted',
        'daily_login_streak' => 'daily_login_streak',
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

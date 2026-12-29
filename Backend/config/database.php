<?php

use App\Support\TextMatch;

return [
    'connections' => [
        // Una conexión no se mezcla con la del framework: va entera.
        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DATABASE_URL', env('DB_URL')),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'server_options' => ['pg_trgm.strict_word_similarity_threshold' => TextMatch::INDEX_SIMILARITY],
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            // Los valores de una consulta fallida pueden ser el texto de un mensaje privado, y el error acaba en los logs.
            'mask_bindings_in_exception_messages' => true,
        ],
    ],
];

<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Solo los orígenes listados en FRONTEND_URL (separados por comas). Sin valor por defecto: si falta la variable, no se permite ningún origen.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('FRONTEND_URL', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 86400,

    // El frontend va a autenticarse con la cookie de sesión de Sanctum, que el navegador solo envía entre
    // orígenes si la respuesta y el preflight llevan Access-Control-Allow-Credentials. Con el token Bearer
    // no cambia nada. Exige que allowed_origins sea una lista exacta, sin comodín.
    'supports_credentials' => true,
];

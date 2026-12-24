<?php

use App\OpenApi\KudosErrorResponses;
use App\OpenApi\RespondHelpersReturnType;
use App\OpenApi\SessionCookieSecurity;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

/*
 * Scramble (dedoc/scramble) genera la especificación OpenAPI de /api a partir del código.
 *
 * Es una dependencia de desarrollo: en producción (composer install --no-dev) el paquete no existe,
 * así que no registra rutas y este archivo se carga sin usarse. Por eso aquí solo hay cadenas y
 * ::class, que no cargan la clase; nada de constantes ni enums del paquete, que romperían el
 * arranque. Las claves que no están aquí salen de la configuración del propio paquete.
 */

return [
    // La página /docs/api y /docs/api.json: solo en local (RestrictedDocsAccess) y no hay ninguna
    // Gate viewApiDocs que la abra en otros entornos.
    'middleware' => [
        'web',
        RestrictedDocsAccess::class,
    ],

    'extensions' => [
        RespondHelpersReturnType::class,
        KudosErrorResponses::class,
    ],

    'security_strategy' => SessionCookieSecurity::class,
];

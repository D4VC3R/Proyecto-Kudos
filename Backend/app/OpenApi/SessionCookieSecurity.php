<?php

namespace App\OpenApi;

use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;
use Dedoc\Scramble\Support\Generator\SecurityScheme;

/**
 * Las rutas con auth:sanctum piden la cookie de sesión; el resto se marca como pública. Scramble declara
 * por defecto un token Bearer, que la API no acepta.
 */
class SessionCookieSecurity extends MiddlewareAuthSecurityStrategy
{
    public function __construct()
    {
        parent::__construct(scheme: SecurityScheme::apiKey('cookie', config('session.cookie')));
    }
}

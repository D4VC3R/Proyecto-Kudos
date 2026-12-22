<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Sesión y suspensión en las rutas de la API: solo las de estas listas pueden prescindir de ellas.
 */
class RouteProtectionTest extends TestCase
{
    private const PUBLIC = [
        'GET api/categories',
        'GET api/categories/{category}',
        'GET api/categories/{category}/filters',
        'GET api/categories/{category}/ranking',
        'GET api/comparisons/{code}',
        'GET api/health',
        'GET api/home',
        'GET api/items',
        'GET api/items/{item}',
        'GET api/items/{item}/comments',
        'GET api/items/{item}/similar',
        'GET api/legal',
        'GET api/lists/{list}',
        'GET api/sitemap.xml',
        'GET api/users/ranking',
        'GET api/users/{username}',
        'POST api/login',
        'POST api/recover',
        'POST api/register',
    ];

    /** Una cuenta suspendida también puede cerrar sus sesiones. */
    private const ONLY_SESSION = ['POST api/logout', 'POST api/logout-all'];

    public function test_las_demas_rutas_piden_sesion_y_cuenta_no_suspendida(): void
    {
        $public = [];
        $onlySession = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $name = $route->methods()[0].' '.$route->uri();
            $middleware = $route->gatherMiddleware();

            if (! in_array('auth:sanctum', $middleware, true)) {
                $public[] = $name;
            } elseif (! in_array('not_banned', $middleware, true)) {
                $onlySession[] = $name;
            }
        }

        $this->assertEqualsCanonicalizing(self::PUBLIC, $public);
        $this->assertEqualsCanonicalizing(self::ONLY_SESSION, $onlySession);
    }
}

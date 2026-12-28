<?php

namespace Tests\Feature\Site;

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsNotBanned;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Sesión, suspensión y administración en las rutas de la API: solo las de estas listas se salen de la norma.
 * Por eso las demás clases no necesitan repetir el 401 y el 403 de cada ruta.
 */
class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = [
        'GET api/categories',
        'GET api/categories/{category}',
        'GET api/categories/{category}/filters',
        'GET api/categories/{category}/ranking',
        'GET api/categories/{category}/ranking/curiosities',
        'GET api/comparisons/{code}',
        'GET api/health',
        'GET api/home',
        'GET api/items',
        'GET api/items/{item}',
        'GET api/items/{item}/comments',
        'GET api/items/{item}/relations',
        'GET api/items/{item}/similar',
        'GET api/legal',
        'GET api/lists/{list}',
        'GET api/people/{slug}',
        'GET api/sitemap.xml',
        'GET api/users/ranking',
        'GET api/users/ranking/curiosities',
        'GET api/users/{username}',
        'GET api/watch-providers',
        'POST api/login',
        'POST api/recover',
        'POST api/register',
    ];

    /** Una cuenta suspendida también puede cerrar sus sesiones. */
    private const ONLY_SESSION = ['POST api/logout', 'POST api/logout-all'];

    /** Las demás rutas de administración cuelgan de api/admin. */
    private const ADMIN_OUTSIDE_PREFIX = [
        'DELETE api/categories/{category}',
        'DELETE api/items/{item}',
        'POST api/categories',
        'POST api/items',
        'PUT api/categories/{category}',
    ];

    public function test_las_demas_rutas_piden_sesion_cuenta_no_suspendida_y_rol_de_admin_en_el_panel(): void
    {
        $public = [];
        $onlySession = [];
        $adminExceptions = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $name = $route->methods()[0].' '.$route->uri();
            // Con los alias resueltos y sin lo que la ruta excluye con withoutMiddleware().
            $middleware = Route::gatherRouteMiddleware($route);

            if (! in_array(Authenticate::class.':sanctum', $middleware, true)) {
                $public[] = $name;
            } elseif (! in_array(EnsureUserIsNotBanned::class, $middleware, true)) {
                $onlySession[] = $name;
            }

            if (in_array(EnsureUserIsAdmin::class, $middleware, true) !== str_starts_with($route->uri(), 'api/admin/')) {
                $adminExceptions[] = $name;
            }
        }

        $this->assertEqualsCanonicalizing(self::PUBLIC, $public);
        $this->assertEqualsCanonicalizing(self::ONLY_SESSION, $onlySession);
        $this->assertEqualsCanonicalizing(self::ADMIN_OUTSIDE_PREFIX, $adminExceptions);
    }

    public function test_el_panel_rechaza_a_un_usuario_normal(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/admin/items')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden')
            ->assertJsonPath('error.message', 'Acceso denegado, se necesitan permisos de administrador para esta acción.');
    }
}

<?php

/**
 * Cuenta las consultas SQL y mide el tiempo de las rutas principales de la API: una aplicación nueva por petición,
 * la petición pasada por el kernel HTTP y un oyente de QueryExecuted. Cada ruta se pide una vez con la caché vacía ("frío")
 * y --runs veces con la caché llena ("caliente", se da la mediana).
 *
 * Uso y advertencias: docs/backend/rendimiento.md. Desde Backend/:
 *   ./vendor/bin/sail php scripts/count-queries.php --database=kudos_perf_copia
 */

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

const USAGE = <<<'TXT'
Uso: php scripts/count-queries.php --database=<base> [opciones]

  --database=<base>   Base de datos que se mide (obligatoria; nunca kudos_db: el script crea y borra una sesión).
  --runs=<n>          Peticiones en caliente por ruta; se da la mediana (7).
  --redis-db=<n>      Base de Redis de la caché, que se vacía antes de cada ruta (15; ni 0 ni 1, las de desarrollo).
  --category=<slug>   Categoría de los listados y del ranking (peliculas).
  --item=<id>         Ítem de la ficha (el activo más popular de la categoría).
  --profile=<usuario> Perfil público (el público con más votos).
  --user=<usuario>    Usuario de las rutas con sesión (el que más votos tiene).
  --only=<regex>      Solo las rutas cuya etiqueta o URL casen con la expresión (sin delimitadores).
  --sql               Lista las consultas en frío de cada ruta y marca las repetidas.
  --help              Esta ayuda.

TXT;

$options = getopt('', ['database:', 'runs:', 'redis-db:', 'category:', 'item:', 'profile:', 'user:', 'only:', 'sql', 'help']);

if (isset($options['help'])) {
    fwrite(STDOUT, USAGE);
    exit(0);
}

$database = $options['database'] ?? null;
$runs = (int) ($options['runs'] ?? 7);
$redisDb = (string) ($options['redis-db'] ?? '15');

if ($database === null || $database === '') {
    fwrite(STDERR, "Falta --database.\n\n".USAGE);
    exit(2);
}
// La base de desarrollo no se toca: el script crea una sesión, que cada petición actualiza.
if ($database === 'kudos_db') {
    fwrite(STDERR, "No se mide sobre kudos_db: usa una copia (docs/backend/rendimiento.md §1).\n");
    exit(2);
}
// Vaciar la caché es FLUSHDB: en la base de la caché o de la cola de desarrollo se perderían sus datos.
if (! ctype_digit($redisDb) || in_array($redisDb, ['0', '1'], true)) {
    fwrite(STDERR, "--redis-db tiene que ser un número distinto de 0 y 1 (las bases de Redis de desarrollo).\n");
    exit(2);
}
if ($runs < 1) {
    fwrite(STDERR, "--runs tiene que ser al menos 1.\n");
    exit(2);
}

// Antes de arrancar Laravel: el .env no pisa las variables que ya existen. Sin cola real (nada se encola en el
// Redis de desarrollo) y sin modo depuración, como en producción.
foreach ([
    'DB_DATABASE' => $database,
    'REDIS_CACHE_DB' => $redisDb,
    'CACHE_STORE' => 'redis',
    'QUEUE_CONNECTION' => 'null',
    'SESSION_DRIVER' => 'database',
    'APP_DEBUG' => 'false',
] as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

$basePath = dirname(__DIR__);
require $basePath.'/vendor/autoload.php';

/** Arranca una aplicación nueva y conectada: el arranque y la conexión no entran en la medida. */
function bootApplication(string $basePath): array
{
    /** @var Application $app */
    $app = require $basePath.'/bootstrap/app.php';
    $kernel = $app->make(HttpKernel::class);
    // Algunos proveedores usan la URL al arrancar; handle() la sustituye por la de la petición medida.
    $app->instance('request', Request::create('http://localhost/'));
    $kernel->bootstrap();
    // Escribe una sesión y vacía una base de Redis: nunca fuera de local, y sin llegar a conectar.
    if (! $app->isLocal()) {
        fwrite(STDERR, 'count-queries.php solo se ejecuta en local (APP_ENV=local). Entorno actual: '.$app->environment().".\n");
        exit(2);
    }
    // Con la configuración cacheada, las variables de entorno no cuentan: se comprueba la configuración efectiva,
    // no los argumentos (puestos en $_ENV antes de arrancar), para no medir kudos_db ni vaciar una base de Redis
    // de desarrollo.
    $effective = [
        'la base de datos' => [DB::connection()->getDatabaseName(), $_ENV['DB_DATABASE']],
        'la base de Redis de la caché' => [(string) config('database.redis.cache.database'), $_ENV['REDIS_CACHE_DB']],
        'el almacén de caché' => [(string) config('cache.default'), 'redis'],
    ];
    foreach ($effective as $name => [$actual, $expected]) {
        if ($actual !== $expected) {
            fwrite(STDERR, "En la configuración que carga Laravel, {$name} es «{$actual}» y no «{$expected}». ¿Está cacheada la configuración? (php artisan config:clear)\n");
            exit(2);
        }
    }
    DB::connection()->getPdo();

    return [$app, $kernel];
}

/**
 * Pasa una petición por el kernel de una aplicación nueva y devuelve sus consultas, el tiempo y la respuesta.
 *
 * @param  array<string, string>  $cookies  La cookie de sesión, o vacío para un invitado.
 */
function measure(string $basePath, string $uri, array $cookies): array
{
    [$app, $kernel] = bootApplication($basePath);

    $queries = [];
    $app['events']->listen(QueryExecuted::class, function (QueryExecuted $event) use (&$queries) {
        $queries[] = ['sql' => $event->sql, 'time' => $event->time];
    });

    $server = ['HTTP_ACCEPT' => 'application/json'];
    if ($cookies !== []) {
        // Sanctum solo lee la cookie si la petición viene del frontend.
        $server['HTTP_ORIGIN'] = 'http://'.config('sanctum.stateful')[0];
    }
    $request = Request::create($uri, 'GET', cookies: $cookies, server: $server);

    $start = hrtime(true);
    $response = $kernel->handle($request);
    $elapsed = (hrtime(true) - $start) / 1e6;
    $kernel->terminate($request, $response);

    $result = [
        'status' => $response->getStatusCode(),
        'bytes' => strlen((string) $response->getContent()),
        'time' => $elapsed,
        'sql_time' => array_sum(array_column($queries, 'time')),
        'queries' => $queries,
    ];

    $app->flush();

    return $result;
}

function median(array $values): float
{
    sort($values);
    $count = count($values);
    $middle = intdiv($count, 2);

    return $count % 2 ? (float) $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
}

// Datos de las rutas: categoría, ficha, perfil público y usuario con sesión.
[$app] = bootApplication($basePath);
$categorySlug = $options['category'] ?? 'peliculas';
$category = Category::query()->where('slug', $categorySlug)->first();
if ($category === null) {
    fwrite(STDERR, "No existe la categoría {$categorySlug} en {$database}.\n");
    exit(1);
}

$itemId = $options['item'] ?? Item::query()
    ->where('category_id', $category->id)
    ->where('status', Item::STATUS_ACTIVE)
    ->orderByDesc('popularity')
    ->value('id');

$mostVoted = fn ($query) => $query
    ->withCount(['votes' => fn ($votes) => $votes->where('type', Vote::TYPE_VOTE)])
    ->orderByDesc('votes_count')
    ->orderBy('username');

$profileName = $options['profile'] ?? $mostVoted(User::query()->whereHas('profile', fn ($q) => $q->where('is_public', true)))->value('username');
$user = isset($options['user'])
    ? User::query()->where('username', $options['user'])->first()
    : $mostVoted(User::query()->where('is_banned', false))->first();

if ($itemId === null || $profileName === null || $user === null) {
    fwrite(STDERR, "Faltan datos para las rutas (ítem, perfil público o usuario). ¿Está ampliada la base? (VolumeSeeder)\n");
    exit(1);
}

// Una sesión abierta y su cookie, cifrada como la espera EncryptCookies.
$session = Session::driver();
$session->put(Auth::guard('web')->getName(), $user->id);
$session->save();
$sessionId = $session->getId();
$cookie = $session->getName();
$sessionCookie = [$cookie => Crypt::encryptString(CookieValuePrefix::create($cookie, Crypt::getKey()).$sessionId)];
$app->flush();

$guest = [
    'Portada' => '/api/home',
    'Ranking de usuarios' => '/api/users/ranking?page=1',
    'Curiosidades de los usuarios' => '/api/users/ranking/curiosities',
    'Categorías' => '/api/categories',
    'Ranking de la categoría' => "/api/categories/{$categorySlug}/ranking?per_page=12",
    'Curiosidades de la categoría' => "/api/categories/{$categorySlug}/ranking/curiosities",
    'Listado de la categoría' => "/api/items?category_slug={$categorySlug}&discoverable=1&per_page=20",
    'Explorar' => "/api/items?category_slug={$categorySlug}&per_page=20",
    // Netflix (8) y Amazon Prime Video (119).
    'Explorar en mis plataformas' => "/api/items?category_slug={$categorySlug}&watch_providers[]=8&watch_providers[]=119&per_page=20",
    'Plataformas' => '/api/watch-providers',
    'Ficha' => "/api/items/{$itemId}",
    'Similares' => "/api/items/{$itemId}/similar",
    'Comentarios' => "/api/items/{$itemId}/comments",
    'Perfil público' => "/api/users/{$profileName}",
];
$authenticated = [
    'Portada' => '/api/home',
    'Ficha' => "/api/items/{$itemId}",
    'Similares' => "/api/items/{$itemId}/similar",
    'Ranking de usuarios' => '/api/users/ranking?page=1',
    'Perfil propio (mínimo)' => '/api/profile/minimal',
    'Perfil propio' => '/api/profile',
    'Notificaciones' => '/api/notifications?per_page=10',
];

$routes = [];
foreach ($guest as $label => $uri) {
    $routes[] = ['label' => "{$label} (invitado)", 'uri' => $uri, 'cookies' => []];
}
foreach ($authenticated as $label => $uri) {
    $routes[] = ['label' => "{$label} (con sesión)", 'uri' => $uri, 'cookies' => $sessionCookie];
}
if (isset($options['only'])) {
    $pattern = '~'.str_replace('~', '\~', $options['only']).'~u';
    $routes = array_values(array_filter($routes, fn ($route) => preg_match($pattern, $route['label'].' '.$route['uri'])));
}

fwrite(STDOUT, sprintf(
    "Base: %s · Redis de caché: %s · Ítem: %s · Perfil: %s · Usuario: %s · %d en caliente\n\n",
    $database, $redisDb, $itemId, $profileName, $user->username, $runs,
));

$rows = [];
$details = [];
try {
    // Petición de calentamiento, que no se mide: la primera del proceso carga las clases y tarda unos 50 ms más.
    if ($routes !== []) {
        measure($basePath, $routes[0]['uri'], $routes[0]['cookies']);
    }

    foreach ($routes as $route) {
        [$app] = bootApplication($basePath);
        Cache::flush();
        $app->flush();

        $cold = measure($basePath, $route['uri'], $route['cookies']);
        $warm = [];
        for ($i = 0; $i < $runs; $i++) {
            $warm[] = measure($basePath, $route['uri'], $route['cookies']);
        }

        $statuses = array_unique(array_merge([$cold['status']], array_column($warm, 'status')));
        $rows[] = [
            $route['label'],
            'GET '.$route['uri'],
            implode(',', $statuses),
            count($cold['queries']).' / '.median(array_map(fn ($run) => count($run['queries']), $warm)),
            sprintf('%.0f (%.0f)', $cold['time'], $cold['sql_time']),
            sprintf('%.0f (%.0f)', median(array_column($warm, 'time')), median(array_column($warm, 'sql_time'))),
            sprintf('%.1f kB', $cold['bytes'] / 1000),
        ];
        $details[] = [$route, $cold['queries']];
    }
} finally {
    [$app] = bootApplication($basePath);
    DB::table('sessions')->where('id', $sessionId)->delete();
    Cache::flush();
    $app->flush();
}

$header = ['Ruta', 'Petición', 'Estado', 'Consultas (frío / caliente)', 'Frío ms (SQL)', 'Caliente ms (SQL)', 'Respuesta'];
fwrite(STDOUT, '| '.implode(' | ', $header)." |\n");
fwrite(STDOUT, '|'.str_repeat('---|', count($header))."\n");
foreach ($rows as $row) {
    fwrite(STDOUT, '| '.implode(' | ', array_map(fn ($cell) => str_replace('|', '\|', $cell), $row))." |\n");
}

if (isset($options['sql'])) {
    foreach ($details as [$route, $queries]) {
        fwrite(STDOUT, "\n## {$route['label']}: GET {$route['uri']}\n");
        $repeated = array_count_values(array_column($queries, 'sql'));
        foreach ($queries as $n => $query) {
            $mark = $repeated[$query['sql']] > 1 ? " [×{$repeated[$query['sql']]}]" : '';
            fwrite(STDOUT, sprintf("%3d. %7.2f ms%s  %s\n", $n + 1, $query['time'], $mark, $query['sql']));
        }
    }
}

$failed = array_filter($rows, fn ($row) => $row[2] !== '200');
if ($failed !== []) {
    fwrite(STDERR, "\nAtención: alguna ruta no ha respondido 200 (columna Estado).\n");
    exit(1);
}

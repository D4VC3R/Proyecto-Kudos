<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\Message;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserList;
use App\Support\ApiError;
use App\Support\DatabaseSessionHandler;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proveedor de servicios de la aplicación.
 */
class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Fuera de producción, una relación sin cargar en un listado lanza una excepción en lugar de
        // hacer una consulta por fila: así los N+1 salen en los tests y en local.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Nombres que se guardan en las columnas *_type en lugar de la clase. Los de lo reportable son también los de la
        // API (Report::REPORTABLE_TYPES). Cambiar uno exige migrar los datos.
        Relation::enforceMorphMap([
            'category' => Category::class,
            'comment' => ItemComment::class,
            'item' => Item::class,
            'list' => UserList::class,
            'message' => Message::class,
            'proposal' => Proposal::class,
            'user' => User::class,
        ]);

        // Solo se entra con la cookie de sesión. Sin esto, Sanctum buscaría el Bearer que trajera cualquier petición
        // en personal_access_tokens, que ya no existe, y respondería un 500.
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);

        Session::extend('database', fn ($app) => new DatabaseSessionHandler(
            $app['db']->connection($app['config']['session.connection']),
            $app['config']['session.table'],
            $app['config']['session.lifetime'],
            $app,
        ));

        // Con una cuenta que no existe el login no llega a comprobar ninguna contraseña: se calcula un hash igual
        // de costoso para que el tiempo de respuesta no la delate.
        Event::listen(function (Failed $event) {
            if ($event->user === null) {
                Hash::make('cuenta-inexistente');
            }
        });

        $this->configureRateLimiting();
    }

    /**
     * Límites con nombre, por usuario: importación bajo demanda, cuenta, votos, subidas de imágenes y altas y
     * bajas de dispositivos con push (por minuto), reportes (por hora), «Conectar» (por día) y mensajes (por minuto y por día).
     * Registro, inicio de sesión y recuperación de la cuenta, por IP. Responden 429 con el formato de error de la API y un mensaje propio.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('catalog-search', fn (Request $request) => Limit::perMinute(config('catalog.on_demand.search_per_minute'))
            ->by($this->userOrIp($request))
            ->response($this->tooManyRequests('Has hecho demasiadas búsquedas en el catálogo externo. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('catalog-import', fn (Request $request) => Limit::perMinute(config('catalog.on_demand.import_per_minute'))
            ->by($this->userOrIp($request))
            ->response($this->tooManyRequests('Has añadido demasiados títulos seguidos. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('reports', fn (Request $request) => Limit::perHour(config('kudos.reports.per_hour'))
            ->by($this->userOrIp($request))
            ->response($this->tooManyRequests('Has enviado demasiados reportes. Espera un rato y vuelve a intentarlo.')));

        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(config('kudos.account.per_minute'))
            ->by($this->userOrIp($request))
            ->response($this->tooManyRequests('Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('votes', fn (Request $request) => Limit::perMinute(config('kudos.voting.per_minute'))
            ->by($this->userOrIp($request))
            ->response($this->tooManyRequests('Has votado demasiadas veces seguidas. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('image-uploads', fn (Request $request) => Limit::perMinute(config('kudos.image_uploads.per_minute'))
            ->by($this->userOrIp($request))
            ->response($this->tooManyRequests('Has guardado demasiados cambios seguidos. Espera un minuto y vuelve a intentarlo.')));

        // Solo cuentan las importaciones creadas: elegir las columnas exige volver a enviar el archivo.
        RateLimiter::for('imports', fn (Request $request) => Limit::perDay(config('kudos.imports.per_day'))
            ->by($this->userOrIp($request))
            ->after(fn (Response $response) => $response->getStatusCode() === 201)
            ->response($this->tooManyRequests('Has hecho demasiadas importaciones hoy. Vuelve a intentarlo mañana.')));

        // Solo cuentan los que se guardan. La respuesta es la misma sea quien sea la otra persona, así que el límite tampoco la delata.
        RateLimiter::for('connections', fn (Request $request) => Limit::perDay(config('affinity.connections.per_day'))
            ->by((string) $request->user()->id)
            ->after(fn (Response $response) => $response->getStatusCode() === 200)
            ->response($this->tooManyRequests('Has pulsado «Conectar» demasiadas veces hoy. Vuelve a intentarlo mañana.')));

        // Cuentan todos los intentos. Cada límite lleva su clave: con la misma compartirían el contador.
        RateLimiter::for('messages', fn (Request $request) => [
            Limit::perMinute(config('kudos.chat.per_minute'))
                ->by('minute:'.$request->user()->id)
                ->response($this->tooManyRequests('Has enviado demasiados mensajes seguidos. Espera un minuto y vuelve a intentarlo.')),
            Limit::perDay(config('kudos.chat.per_day'))
                ->by('day:'.$request->user()->id)
                ->response($this->tooManyRequests('Has enviado demasiados mensajes hoy. Vuelve a intentarlo mañana.')),
        ]);

        RateLimiter::for('push', fn (Request $request) => Limit::perMinute(config('kudos.push.per_minute'))
            ->by((string) $request->user()->id)
            ->response($this->tooManyRequests('Has cambiado los avisos demasiadas veces seguidas. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute((int) config('kudos.auth.per_minute'))
            ->by((string) $request->ip())
            ->response($this->tooManyRequests('Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')));

        // Solo cuentan las cuentas creadas: un formulario con errores no gasta el cupo del día.
        RateLimiter::for('registrations', fn (Request $request) => Limit::perDay((int) config('kudos.auth.registrations_per_day'))
            ->by((string) $request->ip())
            ->after(fn (Response $response) => $response->getStatusCode() === 201)
            ->response($this->tooManyRequests('Se han creado demasiadas cuentas desde tu conexión. Vuelve a intentarlo mañana.')));
    }

    private function userOrIp(Request $request): string
    {
        return (string) ($request->user()?->id ?? $request->ip());
    }

    private function tooManyRequests(string $message): Closure
    {
        return fn (Request $request, array $headers) => ApiError::response('too_many_requests', $message, 429, headers: $headers);
    }
}

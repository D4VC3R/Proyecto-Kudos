<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Policies\CategoryPolicy;
use App\Policies\ItemCommentPolicy;
use App\Policies\ItemPolicy;
use App\Policies\ProposalPolicy;
use App\Policies\ReportPolicy;
use App\Policies\UserListPolicy;
use App\Policies\UserPolicy;
use App\Policies\VoteImportPolicy;
use App\Policies\VotePolicy;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proveedor de servicios de la aplicación.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    /**
     * Registra las políticas y los límites de peticiones, y crea las carpetas del framework.
     */
    public function boot(): void
    {
        // Autorreparación de infraestructura: crea las carpetas del framework que Git ignora.
        $this->ensureFrameworkDirectoriesExist();

        // Configuración de Entorno
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Fuera de producción, una relación sin cargar en un listado lanza una excepción en lugar de
        // hacer una consulta por fila: así los N+1 salen en los tests y en local.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Registro de Políticas de Autorización
        Gate::policy(Item::class, ItemPolicy::class);
        Gate::policy(ItemComment::class, ItemCommentPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Proposal::class, ProposalPolicy::class);
        Gate::policy(Vote::class, VotePolicy::class);
        Gate::policy(UserList::class, UserListPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(VoteImport::class, VoteImportPolicy::class);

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
     * Límites con nombre, por usuario: importación bajo demanda, cuenta y subidas de imágenes (por minuto), reportes (por
     * hora), «Conectar» (por día) y mensajes (por minuto y por día).
     * Registro, inicio de sesión y recuperación de la cuenta, por IP. Responden 429 con el formato de error de la API y un mensaje propio.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('catalog-search', fn (Request $request) => Limit::perMinute((int) config('catalog.on_demand.search_per_minute', 10))
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($this->tooManyRequests('Has hecho demasiadas búsquedas en el catálogo externo. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('catalog-import', fn (Request $request) => Limit::perMinute((int) config('catalog.on_demand.import_per_minute', 5))
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($this->tooManyRequests('Has añadido demasiados títulos seguidos. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('reports', fn (Request $request) => Limit::perHour((int) config('kudos.reports.per_hour', 10))
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($this->tooManyRequests('Has enviado demasiados reportes. Espera un rato y vuelve a intentarlo.')));

        RateLimiter::for('account', fn (Request $request) => Limit::perMinute((int) config('kudos.account.per_minute', 5))
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($this->tooManyRequests('Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')));

        RateLimiter::for('image-uploads', fn (Request $request) => Limit::perMinute((int) config('kudos.image_uploads.per_minute', 10))
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($this->tooManyRequests('Has guardado demasiados cambios seguidos. Espera un minuto y vuelve a intentarlo.')));

        // Solo cuentan las importaciones creadas: elegir las columnas exige volver a enviar el archivo.
        RateLimiter::for('imports', fn (Request $request) => Limit::perDay((int) config('kudos.imports.per_day', 5))
            ->by((string) ($request->user()?->id ?? $request->ip()))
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

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute((int) config('kudos.auth.per_minute', 6))
            ->by((string) $request->ip())
            ->response($this->tooManyRequests('Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')));

        // Solo cuentan las cuentas creadas: un formulario con errores no gasta el cupo del día.
        RateLimiter::for('registrations', fn (Request $request) => Limit::perDay((int) config('kudos.auth.registrations_per_day', 20))
            ->by((string) $request->ip())
            ->after(fn (Response $response) => $response->getStatusCode() === 201)
            ->response($this->tooManyRequests('Se han creado demasiadas cuentas desde tu conexión. Vuelve a intentarlo mañana.')));
    }

    private function tooManyRequests(string $message): Closure
    {
        return fn (Request $request, array $headers) => response()->json([
            'error' => ['code' => 'too_many_requests', 'message' => $message],
        ], 429, $headers);
    }

    /**
     * Crea los directorios temporales que Git ignora pero que Laravel necesita
     * para gestionar cachés o sesiones.
     */
    private function ensureFrameworkDirectoriesExist(): void
    {
        $directories = [
            storage_path('framework/views'),
            storage_path('framework/cache/data'),
            storage_path('framework/sessions'),
        ];

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
        }
    }
}

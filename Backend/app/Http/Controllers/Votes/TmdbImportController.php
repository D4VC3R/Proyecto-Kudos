<?php

namespace App\Http\Controllers\Votes;

use App\Actions\Votes\CreateTmdbImportAction;
use App\Catalog\Clients\TmdbClient;
use App\Catalog\Exceptions\CatalogUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Votes\VoteImportResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Importación de las notas de una cuenta de TMDB. El request token se guarda en la sesión que lo pide y nunca se acepta
 * de fuera: nadie puede terminar la conexión de otra persona.
 */
class TmdbImportController extends Controller
{
    private const SESSION_KEY = 'tmdb_import';

    /** Lo que TMDB mantiene válido un request token sin aprobar. */
    private const EXPIRES_IN_MINUTES = 15;

    public function __construct(private readonly CreateTmdbImportAction $createImport) {}

    /**
     * POST /api/imports/tmdb: pide permiso a TMDB y devuelve la página en la que la persona lo aprueba.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $token = $this->createImport->requestToken($request->user());
        } catch (CatalogUnavailableException) {
            return $this->unavailable();
        }

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $request->user()->id,
            'request_token' => $token,
            'expires_at' => now()->addMinutes(self::EXPIRES_IN_MINUTES)->getTimestamp(),
        ]);

        return $this->respondData(['approval_url' => TmdbClient::APPROVAL_URL.'?'.http_build_query(['request_token' => $token])]);
    }

    /**
     * POST /api/imports/tmdb/complete: al volver de TMDB, crea la importación y empieza a leer las listas.
     */
    public function complete(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if ($pending === null || $pending['user_id'] !== $request->user()->id) {
            return $this->respondError('tmdb_not_requested', 'No has empezado esta conexión con TMDB desde esta sesión. Vuelve a conectar tu cuenta.', status: 422);
        }

        if ($pending['expires_at'] <= now()->getTimestamp()) {
            return $this->respondError('tmdb_expired', 'El permiso de TMDB caduca a los 15 minutos. Vuelve a conectar tu cuenta.', status: 422);
        }

        try {
            $import = $this->createImport->execute($request->user(), $pending['request_token']);
        } catch (CatalogUnavailableException) {
            return $this->unavailable();
        }

        $request->session()->forget(self::SESSION_KEY);

        return $import === null
            ? $this->respondError('tmdb_not_approved', 'TMDB no nos ha dado permiso para leer tus notas, así que no hemos importado nada.', status: 422)
            : $this->respondMutation('Estamos leyendo tus notas de TMDB.', new VoteImportResource($import), status: 201);
    }

    private function unavailable(): JsonResponse
    {
        return $this->respondError('catalog_unavailable', 'TMDB no responde. Inténtalo de nuevo en unos minutos.', status: 503);
    }
}

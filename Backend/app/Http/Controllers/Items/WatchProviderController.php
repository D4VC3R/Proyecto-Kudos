<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Services\Items\WatchProvidersService;
use Illuminate\Http\JsonResponse;

/**
 * Plataformas de vídeo en las que está algún título del catálogo.
 */
class WatchProviderController extends Controller
{
    /**
     * GET /api/watch-providers: público. De más a menos títulos por suscripción o gratis. Los ids son los que admiten
     * PUT /api/profile (watch_provider_ids) y GET /api/items (watch_providers[]).
     *
     * @operationId items.watchProviders
     */
    public function __invoke(WatchProvidersService $watchProviders): JsonResponse
    {
        return $this->respondData($watchProviders->all());
    }
}

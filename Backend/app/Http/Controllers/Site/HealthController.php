<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Site\HealthCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * GET /api/health: salud completa de la API (base de datos, Redis y cola), la que vigila el workflow
 * de uptime.yml. /up sigue diciendo solo que Laravel arranca.
 */
class HealthController extends Controller
{
    /**
     * 200 si todo responde y 503 si algo falla. La respuesta no dice qué ha fallado ni por qué, porque
     * la ruta es pública: el detalle queda en el log.
     *
     * @operationId health.health
     */
    public function __invoke(HealthCheckService $health): JsonResponse
    {
        $failures = $health->failures();

        if ($failures !== []) {
            Log::warning('Comprobación de salud fallida.', ['failures' => $failures]);

            $response = $this->respondError(
                'service_unavailable',
                'El servicio no está disponible en este momento.',
                status: 503,
            );
        } else {
            $response = $this->respondData(['status' => 'ok']);
        }

        // Que ninguna caché intermedia sirva un estado antiguo.
        return $response->header('Cache-Control', 'no-store');
    }
}

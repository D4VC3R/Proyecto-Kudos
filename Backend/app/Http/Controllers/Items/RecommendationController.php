<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Resources\Items\ItemListResource;
use App\Services\Items\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recomendaciones del usuario.
 */
class RecommendationController extends Controller
{
    public function __construct(private readonly RecommendationService $recommendationService) {}

    /**
     * GET /api/recommendations: filas "Porque te gustó X" a partir de las últimas valoraciones altas y
     * "Porque quieres ver X" a partir de la wishlist; después, lo que ha gustado a sus personas afines, sin decir quiénes
     * ni cuántas, y, sin filas de valoraciones, los populares de sus intereses (en las dos, because = null). reason:
     * rating | wishlist | affinity | popular. meta.strategy: content si hay alguna fila de similares; si no, popular.
     */
    public function index(Request $request): JsonResponse
    {
        $result = $this->recommendationService->forUser($request->user());

        $data = array_map(fn (array $group) => [
            'reason' => $group['reason'],
            'because' => $group['because'] ? new ItemListResource($group['because']) : null,
            'items' => ItemListResource::collection($group['items']),
        ], $result['groups']);

        return $this->respondData($data, ['strategy' => $result['strategy']]);
    }
}

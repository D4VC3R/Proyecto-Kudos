<?php

namespace App\Http\Controllers\Recommendation;

use App\Http\Controllers\Controller;
use App\Http\Resources\ItemListResource;
use App\Services\RecommendationService;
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
     * "Porque quieres ver X" a partir de la wishlist; sin filas de valoraciones, cierra una de populares de sus
     * intereses (because = null). reason: rating | wishlist | popular. meta.strategy: content si hay alguna fila de
     * similares; si no, popular.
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

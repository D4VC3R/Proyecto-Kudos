<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Resources\Items\CategoryResource;
use App\Http\Resources\Items\ItemListResource;
use App\Http\Resources\Lists\UserListResource;
use App\Services\Items\HomeFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Portada.
 */
class HomeController extends Controller
{
    /**
     * GET /api/home: público. Con sesión, "Para ti" sale de las recomendaciones y los ítems llevan
     * el voto del usuario; sin ella, "Para ti" son los populares de las categorías activas.
     */
    public function index(Request $request, HomeFeedService $feed): JsonResponse
    {
        $result = $feed->forViewer($request->user());

        return $this->respondData([
            'for_you' => [
                'strategy' => $result['for_you']['strategy'],
                'groups' => array_map(fn (array $group) => [
                    'reason' => $group['reason'],
                    'because' => $group['because'] ? new ItemListResource($group['because']) : null,
                    'items' => ItemListResource::collection($group['items']),
                ], $result['for_you']['groups']),
            ],
            'new_releases' => ItemListResource::collection($result['new_releases']),
            'editorial_lists' => UserListResource::collection($result['editorial_lists']),
            'top_rated' => ItemListResource::collection($result['top_rated']),
            'categories' => CategoryResource::collection($result['categories']),
        ]);
    }
}

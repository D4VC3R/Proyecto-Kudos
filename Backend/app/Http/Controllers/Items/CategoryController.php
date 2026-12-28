<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListCategoryRankingRequest;
use App\Http\Resources\Items\CategoryCuriosityResource;
use App\Http\Resources\Items\CategoryFilterResource;
use App\Http\Resources\Items\CategoryRankingResource;
use App\Http\Resources\Items\CategoryResource;
use App\Http\Resources\Items\ItemDetailResource;
use App\Models\Category;
use App\Services\Items\CategoryCoversService;
use App\Services\Items\CategoryCuriositiesService;
use App\Services\Items\CategoryFiltersService;
use App\Services\Items\NextCategoryItemService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function index(CategoryCoversService $covers): JsonResponse
    {
        return $this->respondData(CategoryResource::collection($covers->load(Category::withItemCount()->listed()->get())));
    }

    public function show(Category $category): JsonResponse
    {
        $this->ensureActive($category);

        return $this->respondData(new CategoryResource($category->loadItemCount()));
    }

    public function ranking(ListCategoryRankingRequest $request, Category $category): JsonResponse
    {
        $this->ensureActive($category);

        $items = $category->getRankingPaginator((int) ($request->validated('per_page') ?? 10));

        // El total del paginador ya es el recuento de ítems activos de la categoría: no se vuelve a contar.
        $category->setAttribute('items_count', $items->total());

        return $this->respondData(new CategoryRankingResource([
            'category' => $category,
            'ranking' => $items,
        ]), $this->paginationMeta($items));
    }

    public function curiosities(Category $category, CategoryCuriositiesService $curiosities): JsonResponse
    {
        $this->ensureActive($category);

        return $this->respondData(CategoryCuriosityResource::collection($curiosities->forCategory($category)));
    }

    /**
     * GET /api/categories/{category}/filters: atributos por los que se puede filtrar GET /api/items, con sus valores más frecuentes.
     */
    public function filters(Category $category, CategoryFiltersService $categoryFilters): JsonResponse
    {
        $this->ensureActive($category);

        return $this->respondData(CategoryFilterResource::collection($categoryFilters->forCategory($category)));
    }

    public function nextItem(Request $request, Category $category, NextCategoryItemService $nextCategoryItem): JsonResponse|Response
    {
        $this->ensureActive($category);

        $result = $nextCategoryItem->getNextItem($request->user(), $category);

        if ($result === null) {
            return response()->noContent();
        }

        return $this->respondData(
            data: new ItemDetailResource($result['item']),
            meta: ['remaining' => $result['remaining'], 'remaining_total' => $result['remaining_total']],
        );
    }

    /**
     * Una categoría inactiva no existe para las rutas públicas: 404 con el mismo formato que un slug inexistente.
     */
    private function ensureActive(Category $category): void
    {
        if (! $category->is_active) {
            throw (new ModelNotFoundException)->setModel(Category::class, [$category->getKey()]);
        }
    }
}

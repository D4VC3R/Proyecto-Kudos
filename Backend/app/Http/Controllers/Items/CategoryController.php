<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\DeleteCategoryRequest;
use App\Http\Requests\Items\GetNextCategoryItemRequest;
use App\Http\Requests\Items\ListCategoryRankingRequest;
use App\Http\Requests\Items\StoreCategoryRequest;
use App\Http\Requests\Items\UpdateCategoryRequest;
use App\Http\Resources\Items\CategoryFilterResource;
use App\Http\Resources\Items\CategoryRankingResource;
use App\Http\Resources\Items\CategoryResource;
use App\Http\Resources\Items\CategoryWithItemsResource;
use App\Http\Resources\Items\ItemDetailResource;
use App\Models\Category;
use App\Services\Items\CategoryFiltersService;
use App\Services\Items\NextCategoryItemService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Controlador para gestionar categorías.
 * Proporciona endpoints para listar, crear, mostrar detalles, actualizar y eliminar categorías,
 * así como obtener el ranking de ítems por categoría y el siguiente ítem a votar.
 */
class CategoryController extends Controller
{
    public function __construct(
        protected NextCategoryItemService $nextCategoryItemService,
    ) {}

    public function index(): JsonResponse
    {
        // Usamos withItemCount() a nivel de BD para evitar el problema N+1 al iterar sobre las categorías.
        // Solo las categorías activas, por sort_order y después por nombre.
        $categories = Category::withItemCount()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $this->respondData(CategoryResource::collection($categories));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        return $this->respondMutation('Categoría creada con éxito.', new CategoryResource($category->fresh()->loadItemCount()), status: 201);
    }

    public function show(Category $category): JsonResponse
    {
        $this->ensureActive($category);

        $category->loadCount('items');

        return $this->respondData(new CategoryWithItemsResource($category));
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        return $this->respondMutation('Categoría actualizada correctamente.', new CategoryResource($category->fresh()->loadItemCount()));
    }

    public function destroy(DeleteCategoryRequest $request, Category $category): JsonResponse
    {
        // Cuenta todos los ítems, también los inactivos: cualquiera de ellos impide borrar la categoría.
        $itemsCount = $category->items()->count();

        if ($itemsCount > 0) {
            return $this->respondError(
                code: 'conflict',
                message: "No se puede eliminar la categoría porque tiene {$itemsCount} ítems asociados.",
                status: 409
            );
        }

        $categoryName = $category->name;
        $category->delete();

        return $this->respondMutation("Categoría '{$categoryName}' eliminada correctamente.");
    }

    // El ranking se obtiene a través de una consulta optimizada en el modelo Category, que calcula el puntaje total de cada ítem y los ordena.
    public function ranking(ListCategoryRankingRequest $request, Category $category): JsonResponse
    {
        $this->ensureActive($category);

        $perPage = (int) ($request->validated('per_page') ?? 10);
        $items = $category->getRankingPaginator($perPage);

        // El total del paginador ya es el recuento de ítems activos de la categoría: no se vuelve a contar.
        $category->setAttribute('items_count', $items->total());

        return $this->respondData(new CategoryRankingResource([
            'category' => $category,
            'ranking' => $items,
        ]), meta: [
            ...$this->paginationMeta($items),
        ]);
    }

    /**
     * GET /api/categories/{category}/filters: atributos por los que se puede filtrar GET /api/items, con sus valores más frecuentes.
     */
    public function filters(Category $category, CategoryFiltersService $categoryFilters): JsonResponse
    {
        $this->ensureActive($category);

        return $this->respondData(CategoryFilterResource::collection($categoryFilters->forCategory($category)));
    }

    // El siguiente ítem se obtiene a través de un servicio que selecciona el ítem más adecuado para el usuario, teniendo en cuenta su historial de votos y el estado de los ítems en la categoría.
    public function nextItem(GetNextCategoryItemRequest $request, Category $category): JsonResponse|Response
    {
        $this->ensureActive($category);

        $result = $this->nextCategoryItemService->getNextItem($request->user(), $category);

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
     * Las rutas de administración (update, destroy) no la llaman: el admin sigue pudiendo editarla o borrarla.
     */
    private function ensureActive(Category $category): void
    {
        if (! $category->is_active) {
            throw (new ModelNotFoundException)->setModel(Category::class, [$category->getKey()]);
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Resources\Items\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class AdminCategoryController extends Controller
{
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        return $this->respondMutation('Categoría creada con éxito.', new CategoryResource($category->fresh()->loadItemCount()), status: 201);
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        return $this->respondMutation('Categoría actualizada correctamente.', new CategoryResource($category->fresh()->loadItemCount()));
    }

    public function destroy(Category $category): JsonResponse
    {
        // Cuenta todos los ítems, también los inactivos y los borrados: cualquiera de ellos impide borrar la categoría.
        $itemsCount = $category->items()->withTrashed()->count();

        if ($itemsCount > 0) {
            return $this->respondError(
                code: 'conflict',
                message: "No se puede eliminar la categoría porque tiene {$itemsCount} ítems asociados, contando los borrados.",
                status: 409
            );
        }

        $category->delete();

        return $this->respondMutation("Categoría '{$category->name}' eliminada correctamente.");
    }
}

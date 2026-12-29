<?php

namespace App\Services\Items;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Portadas de las categorías: los títulos más populares de cada una que tienen imagen, para representarla.
 *
 * Se cachean los IDs y no los títulos: uno que se desactiva deja de salir al momento.
 */
class CategoryCoversService
{
    /**
     * Pone en cada categoría la relación `covers`.
     *
     * @param  Collection<int, Category>  $categories
     * @return Collection<int, Category>
     */
    public function load(Collection $categories): Collection
    {
        $ids = $categories->mapWithKeys(fn (Category $category) => [$category->id => Cache::remember(
            "category-covers:{$category->id}",
            now()->addMinutes(config('discovery.covers.cache_minutes')),
            fn () => $this->popularIds($category),
        )]);

        $items = Item::query()->active()->whereKey($ids->flatten())
            ->get(['id', 'name', 'images', 'vote_avg', 'vote_count']) // lo que usa ItemMinimalResource
            ->keyBy('id');

        return $categories->each(fn (Category $category) => $category->setRelation(
            'covers',
            collect($ids[$category->id])->map(fn (string $id) => $items->get($id))->filter()->values(),
        ));
    }

    /**
     * @return list<string>
     */
    private function popularIds(Category $category): array
    {
        return $category->items()
            ->active()
            ->discoverable()
            ->whereJsonLength('images', '>', 0)
            ->orderByDesc('popularity')
            ->orderBy('id')
            ->limit(config('discovery.covers.per_category'))
            ->pluck('id')
            ->all();
    }
}

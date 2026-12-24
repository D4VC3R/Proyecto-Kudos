<?php

namespace Tests\Feature\Items;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Filtro del listado por la categoría: por su id o por su slug, que se resuelve a category_id antes de consultar los ítems.
 */
class ItemCategoryFilterTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    #[TestWith(['category_slug', 'slug'])]
    #[TestWith(['category_id', 'id'])]
    public function test_filtrar_por_categoria_devuelve_solo_sus_items(string $parameter, string $column): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category, ['name' => 'Matrix']);
        $this->createItem($this->createCategory('series', 'Series'), ['name' => 'Dark']);

        $this->getJson("/api/items?{$parameter}={$category->$column}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $item->id);
    }

    public function test_la_consulta_de_items_filtra_por_category_id_y_no_por_el_slug(): void
    {
        $this->createItem($this->createCategory());

        $this->countQueries(fn () => $this->getJson('/api/items?category_slug=peliculas')->assertOk());

        $itemQueries = array_values(preg_grep('/^select \* from "items"/', array_column(DB::getQueryLog(), 'query')));
        $this->assertCount(1, $itemQueries);
        $this->assertStringContainsString('"category_id" in (?)', $itemQueries[0]);
        $this->assertStringNotContainsString('"slug"', $itemQueries[0]);
    }

    #[DataProvider('ids_no_validos')]
    public function test_un_category_id_no_valido_responde_422(string $query, string $message): void
    {
        $this->getJson("/api/items?{$query}")
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details', ['category_id' => [$message]]);
    }

    public static function ids_no_validos(): array
    {
        return [
            'no es un UUID' => ['category_id=abc', 'El campo categoría debe ser un UUID válido.'],
            'una lista' => ['category_id[]=abc', 'El campo categoría debe ser un UUID válido.'],
            'un UUID sin categoría' => ['category_id=00000000-0000-4000-8000-000000000000', 'El valor seleccionado en categoría no es válido.'],
        ];
    }
}

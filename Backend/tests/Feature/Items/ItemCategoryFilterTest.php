<?php

namespace Tests\Feature\Items;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Filtro del listado por el slug de la categoría: se resuelve a category_id antes de consultar los ítems.
 */
class ItemCategoryFilterTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_filtrar_por_slug_devuelve_solo_los_items_de_esa_categoria(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');
        $pelicula = $this->createItem($peliculas, ['name' => 'Matrix']);
        $this->createItem($series, ['name' => 'Dark']);

        $this->getJson('/api/items?category_slug=peliculas')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pelicula->id);
    }

    public function test_la_consulta_de_items_filtra_por_category_id_y_no_por_el_slug(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $this->createItem($peliculas);

        $itemQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$itemQueries) {
            if (Str::startsWith($query->sql, 'select * from "items"')) {
                $itemQueries[] = $query->sql;
            }
        });

        $this->getJson('/api/items?category_slug=peliculas')->assertOk();

        $this->assertCount(1, $itemQueries);
        $this->assertStringContainsString('"category_id" in (?)', $itemQueries[0]);
        $this->assertStringNotContainsString('"slug"', $itemQueries[0]);
    }
}

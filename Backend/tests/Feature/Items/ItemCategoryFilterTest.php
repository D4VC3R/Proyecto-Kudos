<?php

namespace Tests\Feature\Items;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Filtro del listado por la categoría: por su id o por su slug, que se resuelve a category_id antes de consultar los ítems.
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

    public function test_filtrar_por_id_devuelve_solo_los_items_de_esa_categoria(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');
        $pelicula = $this->createItem($peliculas, ['name' => 'Matrix']);
        $this->createItem($series, ['name' => 'Dark']);

        $this->getJson("/api/items?category_id={$peliculas->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pelicula->id);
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
            'no es un UUID' => ['category_id=abc', 'El campo categoría debe ser un identificador válido.'],
            'una lista' => ['category_id[]=abc', 'El campo categoría debe ser un identificador válido.'],
            'un UUID sin categoría' => ['category_id=00000000-0000-4000-8000-000000000000', 'El categoría seleccionado no es válido o no existe.'],
        ];
    }
}

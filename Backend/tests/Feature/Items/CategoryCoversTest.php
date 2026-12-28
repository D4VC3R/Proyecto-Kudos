<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Portadas de las categorías en su listado: los títulos más populares con imagen.
 */
class CategoryCoversTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    public function test_cada_categoria_lleva_sus_titulos_mas_populares_con_imagen(): void
    {
        config(['discovery.covers.per_category' => 2]);
        $movies = $this->createCategory('peliculas', 'Películas', ['sort_order' => 1]);
        $this->createCategory('series', 'Series', ['sort_order' => 2]);
        $this->createItem($movies, ['name' => 'Tercera', 'popularity' => 10]);
        $this->createItem($movies, ['name' => 'Segunda', 'popularity' => 20]);
        $this->createItem($movies, ['name' => 'Primera', 'popularity' => 30]);
        $this->createItem($movies, ['popularity' => 90, 'images' => [], 'description' => str_repeat('Descripción larga. ', 40)]);
        $this->createItem($movies, ['popularity' => 90, 'status' => Item::STATUS_INACTIVE]);
        $this->createItem($movies, ['popularity' => 90, 'description' => null]);

        $response = $this->getJson('/api/categories')->assertOk();

        $this->assertSame(['Primera', 'Segunda'], $response->json('data.0.covers.*.name'));
        $response
            ->assertJsonPath('data.0.covers.0.images.0.variants.thumb', 'items/tests/imagen-thumb.webp')
            ->assertJsonPath('data.1.covers', []);
    }

    public function test_un_titulo_desactivado_deja_de_salir_sin_esperar_a_la_cache(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->getJson('/api/categories')->assertJsonCount(1, 'data.0.covers');

        $item->update(['status' => Item::STATUS_INACTIVE]);

        $this->getJson('/api/categories')->assertJsonCount(0, 'data.0.covers');
    }

    public function test_con_la_cache_llena_las_consultas_no_dependen_del_numero_de_categorias(): void
    {
        $count = function (): int {
            $this->getJson('/api/categories')->assertOk();

            return $this->countQueries(fn () => $this->getJson('/api/categories')->assertOk());
        };

        $this->createItem($this->createCategory());
        $withOne = $count();
        $this->createItem($this->createCategory('series', 'Series'));

        $this->assertSame($withOne, $count());
    }
}

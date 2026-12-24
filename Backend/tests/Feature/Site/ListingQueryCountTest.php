<?php

namespace Tests\Feature\Site;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Los listados no lanzan una consulta por fila: el número de consultas no depende de cuántas salgan.
 */
class ListingQueryCountTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    private function createReleases(Category $category, int $count): void
    {
        foreach (range(1, $count) as $ignored) {
            $this->createItem($category, ['released_at' => now()->toDateString()]);
        }
    }

    public function test_la_portada_hace_las_mismas_consultas_con_pocos_y_con_muchos_items(): void
    {
        $category = $this->createCategory('peliculas', 'Películas');

        $this->createReleases($category, 2);
        $few = $this->countColdQueries(
            fn () => $this->getJson('/api/home')->assertOk()->assertJsonCount(2, 'data.new_releases')
        );

        $this->createReleases($category, 8);
        $many = $this->countColdQueries(
            fn () => $this->getJson('/api/home')->assertOk()->assertJsonCount(10, 'data.new_releases')
        );

        $this->assertSame($few, $many);
    }

    public function test_el_listado_de_items_hace_las_mismas_consultas_con_pocos_y_con_muchos_items(): void
    {
        $category = $this->createCategory('peliculas', 'Películas');

        $this->createReleases($category, 3);
        $few = $this->countColdQueries(
            fn () => $this->getJson('/api/items?per_page=50')->assertOk()->assertJsonCount(3, 'data')
        );

        $this->createReleases($category, 9);
        $many = $this->countColdQueries(
            fn () => $this->getJson('/api/items?per_page=50')->assertOk()->assertJsonCount(12, 'data')
        );

        $this->assertSame($few, $many);
    }

    public function test_el_ranking_de_usuarios_hace_las_mismas_consultas_con_pocos_y_con_muchos_usuarios(): void
    {
        User::factory()->publicProfile()->count(2)->create();
        $few = $this->countColdQueries(
            fn () => $this->getJson('/api/users/ranking')->assertOk()->assertJsonCount(2, 'data.top_page')
        );

        User::factory()->publicProfile()->count(8)->create();
        $many = $this->countColdQueries(
            fn () => $this->getJson('/api/users/ranking')->assertOk()->assertJsonCount(10, 'data.top_page')
        );

        $this->assertSame($few, $many);
    }

    public function test_la_categoria_anidada_en_los_items_mantiene_la_clave_items_count(): void
    {
        $this->createItem($this->createCategory('peliculas', 'Películas'));

        $this->getJson('/api/items')
            ->assertOk()
            ->assertJsonStructure(['data' => [['category' => ['items_count']]]])
            ->assertJsonPath('data.0.category.items_count', null);
    }
}

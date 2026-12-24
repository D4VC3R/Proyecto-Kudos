<?php

namespace Tests\Feature\Items;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class ReservedCategorySlugTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    #[TestWith([['name' => 'Búsquedas', 'slug' => 'buscar']], 'slug')]
    #[TestWith([['name' => 'Búsquedas', 'slug' => 'Buscar']], 'slug con mayúscula')]
    #[TestWith([['name' => 'Buscar']], 'generado con el nombre')]
    public function test_crear_una_categoria_con_un_slug_reservado_da_422(array $payload): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/categories', $payload + ['description' => 'Descripción'])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['slug']]]);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_todos_los_slugs_reservados_se_rechazan(): void
    {
        $this->actingAsAdmin();

        $reserved = config('catalog.reserved_slugs');
        foreach (['buscar', 'descubrir', 'onboarding'] as $slug) {
            $this->assertContains($slug, $reserved);
        }

        foreach ($reserved as $slug) {
            $this->postJson('/api/categories', [
                'name' => "Categoría {$slug}",
                'description' => 'Descripción',
                'slug' => $slug,
            ])->assertStatus(422);
        }
    }

    #[TestWith([['slug' => 'ranking']], 'slug')]
    #[TestWith([['name' => 'Admin']], 'generado con el nombre')]
    public function test_actualizar_una_categoria_a_un_slug_reservado_da_422(array $payload): void
    {
        $this->actingAsAdmin();
        $this->createCategory('peliculas', 'Películas');

        $this->putJson('/api/categories/peliculas', $payload)
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['slug']]]);

        $this->assertDatabaseHas('categories', ['slug' => 'peliculas', 'name' => 'Películas']);
    }

    public function test_actualizar_una_categoria_sin_tocar_el_slug_sigue_funcionando(): void
    {
        $this->actingAsAdmin();
        $this->createCategory('peliculas', 'Películas');

        $response = $this->putJson('/api/categories/peliculas', ['description' => 'Nueva descripción']);

        $response->assertOk();
        $this->assertDatabaseHas('categories', ['slug' => 'peliculas', 'description' => 'Nueva descripción']);
    }
}

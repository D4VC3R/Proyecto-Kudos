<?php

namespace Tests\Feature\Items;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class DiscoverableItemsTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $category = $this->createCategory('peliculas', 'Películas');
        $this->createItem($category, ['name' => 'Ficha completa']);
        $this->createItem($category, ['name' => 'Ficha pobre', 'images' => [], 'description' => 'Item importado.']);
    }

    public function test_una_ficha_pobre_no_aparece_con_discoverable(): void
    {
        $response = $this->getJson('/api/items?category_slug=peliculas&sort_by=vote_avg&sort_order=desc&per_page=20&discoverable=1');

        $response->assertOk();
        $this->assertSame(['Ficha completa'], $response->json('data.*.name'));
    }

    public function test_una_ficha_pobre_si_aparece_en_explorar_y_en_la_busqueda(): void
    {
        $response = $this->getJson('/api/items?category_slug=peliculas&sort_by=vote_avg&sort_order=desc&per_page=20');

        $response->assertOk();
        $this->assertEqualsCanonicalizing(['Ficha completa', 'Ficha pobre'], $response->json('data.*.name'));

        $search = $this->getJson('/api/items?search=pobre');

        $search->assertOk();
        $this->assertSame(['Ficha pobre'], $search->json('data.*.name'));
    }

    public function test_discoverable_debe_ser_booleano(): void
    {
        $this->getJson('/api/items?discoverable=quizas')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['discoverable']]]);
    }

    public function test_el_umbral_de_descubrimiento_es_configurable(): void
    {
        config(['catalog.min_quality_for_discovery' => 90]);

        $response = $this->getJson('/api/items?discoverable=1');

        $response->assertOk();
        $this->assertSame([], $response->json('data.*.name'));
    }
}

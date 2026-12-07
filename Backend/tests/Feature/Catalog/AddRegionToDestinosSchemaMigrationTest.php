<?php

namespace Tests\Feature\Catalog;

use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La migración de datos que añade `region` al attribute_schema de `destinos` en las bases ya sembradas.
 */
class AddRegionToDestinosSchemaMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_07_000000_add_region_to_destinos_attribute_schema.php');
    }

    public function test_añade_region_y_el_down_lo_revierte(): void
    {
        Category::factory()->create(['slug' => 'destinos', 'name' => 'Destinos', 'is_active' => true, 'attribute_schema' => []]);
        $migration = $this->migration();

        $migration->up();

        $places = Category::query()->where('slug', 'destinos')->firstOrFail();
        // assertEquals: jsonb no conserva el orden de las claves.
        $this->assertEquals(WikidataPlaceProvider::ATTRIBUTE_SCHEMA, $places->attribute_schema);
        $this->assertSame(['kind', 'region', 'country', 'population', 'coordinates'], array_column($places->attribute_schema, 'key'));
        $this->assertTrue($places->is_active);

        $migration->down();

        $places = Category::query()->where('slug', 'destinos')->firstOrFail();
        $this->assertSame(['kind', 'country', 'population', 'coordinates'], array_column($places->attribute_schema, 'key'));
        $this->assertTrue($places->is_active);
    }

    public function test_sin_la_categoria_no_hace_nada(): void
    {
        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame(0, Category::query()->count());
    }
}

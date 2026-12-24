<?php

namespace Tests\Feature\Catalog;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Las migraciones de datos que activan categorías o cambian su esquema en las bases ya sembradas.
 */
class CategoryMigrationsTest extends TestCase
{
    use RefreshDatabase;

    private const ACTIVATE_GAMES = '2026_11_04_000000_activate_videojuegos_category';

    private const ACTIVATE_PLACES = '2026_11_05_000000_activate_destinos_category';

    private const ADD_REGION = '2026_12_07_000000_add_region_to_destinos_attribute_schema';

    private function migration(string $name): object
    {
        return require database_path("migrations/{$name}.php");
    }

    #[TestWith([self::ACTIVATE_GAMES, 'videojuegos', IgdbGameProvider::ATTRIBUTE_SCHEMA])]
    // El esquema de entonces no tenía `region`, que añade otra migración posterior.
    #[TestWith([self::ACTIVATE_PLACES, 'destinos', WikidataPlaceProvider::ATTRIBUTE_SCHEMA, 'region'])]
    public function test_activa_la_categoria_con_su_esquema_y_el_down_lo_revierte(string $name, string $slug, array $schema, ?string $laterKey = null): void
    {
        $category = Category::factory()->create(['slug' => $slug, 'is_active' => false, 'attribute_schema' => []]);
        $migration = $this->migration($name);

        $migration->up();

        $category->refresh();
        $this->assertTrue($category->is_active);
        // assertEquals: jsonb no conserva el orden de las claves.
        $this->assertEquals(
            array_values(array_filter($schema, fn (array $field) => $field['key'] !== $laterKey)),
            $category->attribute_schema,
        );

        $migration->down();

        $category->refresh();
        $this->assertFalse($category->is_active);
        $this->assertSame([], $category->attribute_schema);
    }

    public function test_añade_region_y_el_down_lo_revierte(): void
    {
        $places = Category::factory()->create(['slug' => 'destinos', 'is_active' => true, 'attribute_schema' => []]);
        $migration = $this->migration(self::ADD_REGION);

        $migration->up();

        $places->refresh();
        $this->assertEquals(WikidataPlaceProvider::ATTRIBUTE_SCHEMA, $places->attribute_schema);
        $this->assertSame(['kind', 'region', 'country', 'population', 'coordinates'], array_column($places->attribute_schema, 'key'));
        $this->assertTrue($places->is_active);

        $migration->down();

        $places->refresh();
        $this->assertSame(['kind', 'country', 'population', 'coordinates'], array_column($places->attribute_schema, 'key'));
        $this->assertTrue($places->is_active);
    }

    #[TestWith([self::ACTIVATE_GAMES])]
    #[TestWith([self::ACTIVATE_PLACES])]
    #[TestWith([self::ADD_REGION])]
    public function test_sin_la_categoria_no_hace_nada(string $name): void
    {
        $this->migration($name)->up();
        $this->migration($name)->down();

        $this->assertSame(0, Category::query()->count());
    }
}

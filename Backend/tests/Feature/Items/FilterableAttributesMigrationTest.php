<?php

namespace Tests\Feature\Items;

use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La migración que hace filtrables más atributos en las categorías que ya existen.
 */
class FilterableAttributesMigrationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    #[TestWith(['peliculas', TmdbMovieProvider::ATTRIBUTE_SCHEMA, ['year', 'genres']])]
    #[TestWith(['series', TmdbTvProvider::ATTRIBUTE_SCHEMA, ['year', 'genres']])]
    #[TestWith(['destinos', WikidataPlaceProvider::ATTRIBUTE_SCHEMA, ['kind', 'country']])]
    public function test_deja_el_esquema_del_proveedor_y_se_puede_deshacer(string $slug, array $schema, array $previouslyFilterable): void
    {
        $category = $this->createCategory($slug, attrs: ['attribute_schema' => $schema]);
        $migration = require database_path('migrations/2026_12_25_000005_make_more_attributes_filterable_in_categories.php');

        $migration->down();
        $this->assertSame($previouslyFilterable, collect($category->fresh()->attribute_schema)->where('filterable', true)->pluck('key')->all());

        $migration->up();
        // PostgreSQL no conserva el orden de las claves de un jsonb.
        $this->assertEquals($schema, $category->fresh()->attribute_schema);
    }
}

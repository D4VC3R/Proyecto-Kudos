<?php

namespace Tests\Feature\Items;

use App\Models\ItemSource;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * El modelo Item: el slug que se genera al crearlo (nombre en slug + año, con sufijo si colisiona), los casts y sus fuentes.
 */
class ItemModelTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_dos_items_con_el_mismo_nombre_y_anio_tienen_slugs_distintos(): void
    {
        $category = $this->createCategory();
        $first = $this->createItem($category, ['name' => 'El Padrino', 'released_at' => '1972-03-24']);
        $second = $this->createItem($category, ['name' => 'El Padrino', 'released_at' => '1972-03-24']);

        $this->assertSame('el-padrino-1972', $first->fresh()->slug);
        $this->assertSame('el-padrino-1972-2', $second->fresh()->slug);
    }

    public function test_el_slug_sin_anio_es_el_nombre_en_slug(): void
    {
        $category = $this->createCategory();
        $perpetua = $this->createItem($category, ['name' => 'Cadena Perpetua']);
        $amelie = $this->createItem($category, ['name' => 'Amélie']);

        $this->assertSame('cadena-perpetua', $perpetua->fresh()->slug);
        $this->assertSame('amelie', $amelie->fresh()->slug);
    }

    public function test_el_anio_del_slug_sale_de_attributes_si_no_hay_released_at(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category, ['name' => 'Matrix', 'attributes' => ['year' => 1999]]);

        $this->assertSame('matrix-1999', $item->fresh()->slug);
    }

    public function test_no_sobrescribe_un_slug_explicito(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category, ['name' => 'Matrix', 'slug' => 'mi-slug']);

        $this->assertSame('mi-slug', $item->fresh()->slug);
    }

    public function test_el_slug_tiene_en_cuenta_los_items_borrados(): void
    {
        $category = $this->createCategory();
        $first = $this->createItem($category, ['name' => 'Matrix']);
        $first->delete();

        $second = $this->createItem($category, ['name' => 'Matrix']);

        $this->assertSame('matrix', $first->slug);
        $this->assertSame('matrix-2', $second->fresh()->slug);
    }

    public function test_cambiar_el_nombre_no_cambia_el_slug(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category, ['name' => 'Matrix']);

        $item->update(['name' => 'Otro']);

        $this->assertSame('matrix', $item->fresh()->slug);
    }

    public function test_los_campos_del_catalogo_se_castean(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category, [
            'released_at' => '1999-03-31',
            'attributes' => ['year' => 1999, 'genres' => ['Ciencia ficción']],
            'last_synced_at' => '2026-10-01 12:00:00',
            'popularity' => 123.5,
        ])->fresh();

        $this->assertInstanceOf(Carbon::class, $item->released_at);
        $this->assertSame('1999-03-31', $item->released_at->toDateString());
        $this->assertEquals(['year' => 1999, 'genres' => ['Ciencia ficción']], $item->getAttribute('attributes'));
        $this->assertInstanceOf(Carbon::class, $item->last_synced_at);
        $this->assertIsFloat($item->popularity);
        $this->assertSame(123.5, $item->popularity);

        $plain = $this->createItem($category, ['name' => 'Sin atributos'])->fresh();
        $this->assertSame([], $plain->getAttribute('attributes'));
    }

    public function test_sources_devuelve_las_fuentes_del_item(): void
    {
        $item = $this->createItem($this->createCategory());
        ItemSource::query()->create([
            'item_id' => $item->id,
            'provider' => 'tmdb',
            'external_id' => 'movie:603',
            'is_primary' => true,
        ]);
        ItemSource::query()->create([
            'item_id' => $item->id,
            'provider' => 'wikidata',
            'external_id' => 'Q83495',
        ]);

        $sources = $item->fresh('sources.item')->sources;

        $this->assertCount(2, $sources);
        $this->assertTrue($sources->first()->item->is($item));
    }

    public function test_provider_y_external_id_son_unicos(): void
    {
        $category = $this->createCategory();
        $first = $this->createItem($category, ['name' => 'Matrix']);
        $second = $this->createItem($category, ['name' => 'Otra']);
        ItemSource::query()->create(['item_id' => $first->id, 'provider' => 'tmdb', 'external_id' => 'movie:603']);

        $this->expectException(UniqueConstraintViolationException::class);

        ItemSource::query()->create(['item_id' => $second->id, 'provider' => 'tmdb', 'external_id' => 'movie:603']);
    }

    public function test_borrar_definitivamente_un_item_borra_sus_fuentes(): void
    {
        $item = $this->createItem($this->createCategory());
        ItemSource::query()->create(['item_id' => $item->id, 'provider' => 'tmdb', 'external_id' => 'movie:603']);
        $this->assertSame(1, ItemSource::query()->count());

        $item->forceDelete();

        $this->assertSame(0, ItemSource::query()->count());
    }
}

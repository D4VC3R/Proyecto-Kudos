<?php

namespace Tests\Feature\Items;

use App\Models\ItemSource;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Campos nuevos del catálogo en items, item_sources y categories.
 */
class ItemCatalogFieldsTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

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

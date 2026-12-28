<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\DownloadItemImagesJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

class WithdrawImagesCommandTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, FakesRemoteImages, RefreshDatabase;

    public function test_borra_la_portada_y_el_refresco_no_la_vuelve_a_traer(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->fakeHostResolver();
        Http::fake(['coverartarchive.org/*' => fn () => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);
        $item = $this->createItem($this->createCategory('musica', 'Música'), ['images' => []]);
        $images = [[
            'url' => 'https://coverartarchive.org/release-group/portada/front-500',
            'role' => 'cover',
            'license' => '© titular de derechos',
            'author' => null,
            'source_url' => 'https://musicbrainz.org/release-group/portada',
        ]];
        DownloadItemImagesJob::dispatchSync($item->id, $images);
        $this->assertCount(2, Storage::disk('public')->allFiles());

        $this->artisan('catalog:withdraw-images', ['item' => $item->id])->assertSuccessful();
        DownloadItemImagesJob::dispatchSync($item->id, $images);

        $this->assertSame([], $item->fresh()->images);
        $this->assertSame([], Storage::disk('public')->allFiles());
        Http::assertSentCount(1);
    }

    public function test_avisa_si_el_item_no_existe(): void
    {
        $this->artisan('catalog:withdraw-images', ['item' => 'la-ley-innata'])->assertFailed();
    }
}

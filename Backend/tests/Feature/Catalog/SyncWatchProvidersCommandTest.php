<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\SyncWatchProvidersJob;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

class SyncWatchProvidersCommandTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, RefreshDatabase;

    private const LINK = 'https://www.themoviedb.org/tv/1399-juego-de-tronos/watch?locale=ES';

    private const SAVED = ['link' => self::LINK, 'subscription' => [['id' => 8, 'name' => 'Netflix', 'logo_url' => null]], 'free' => [], 'rent' => [], 'buy' => []];

    private Category $series;

    protected function setUp(): void
    {
        parent::setUp();

        $this->series = $this->createCategory('series', 'Series');
    }

    private function item(string $externalId, array $attrs = [], string $provider = 'tmdb'): Item
    {
        $item = $this->createItem($this->series, $attrs);
        $item->sources()->create(['provider' => $provider, 'external_id' => $externalId, 'is_primary' => true]);

        return $item;
    }

    /** Serie con plataformas de hace 7 días, que actualiza la respuesta de TMDB. */
    private function sync(array $results, int $status = 200): Item
    {
        $item = $this->item('tv:1399', [
            'watch_providers' => self::SAVED, 'watch_providers_synced_at' => now()->subDays(7), 'last_synced_at' => now()->subDays(30),
        ]);
        Http::fake(['api.themoviedb.org/3/tv/1399/watch/providers*' => Http::response(['id' => 1399, 'results' => $results], $status)]);
        $this->travel(1)->hours();

        SyncWatchProvidersJob::dispatchSync($item->id);

        return $item;
    }

    public function test_encola_los_titulos_de_tmdb_sin_consultar_o_consultados_hace_7_dias(): void
    {
        $this->travelTo('2026-12-24 06:30:00');
        $this->item('tv:1', ['watch_providers_synced_at' => '2026-12-18 00:00:01']);
        $due = $this->item('tv:2', ['watch_providers_synced_at' => '2026-12-17 07:00:00']);
        $new = $this->item('tv:3');
        $this->item('tv:4', ['status' => Item::STATUS_INACTIVE]);
        $this->item('119171', provider: 'igdb');
        Queue::fake();

        $this->artisan('catalog:sync-watch-providers')->assertSuccessful();

        Queue::assertPushedOn('catalog', SyncWatchProvidersJob::class);
        $this->assertSame([$new->id, $due->id], Queue::pushed(SyncWatchProvidersJob::class)->pluck('itemId')->all());
    }

    public function test_actualiza_las_plataformas_sin_tocar_el_resto_de_la_ficha(): void
    {
        $item = $this->sync(['ES' => ['link' => self::LINK, 'rent' => [
            ['provider_id' => 2, 'provider_name' => 'Apple TV', 'logo_path' => '/apple.jpg', 'display_priority' => 4],
        ]]]);

        $fresh = $item->fresh();
        $this->assertEquals([
            'link' => self::LINK,
            'subscription' => [],
            'free' => [],
            'rent' => [['id' => 2, 'name' => 'Apple TV', 'logo_url' => 'https://image.tmdb.org/t/p/w92/apple.jpg']],
            'buy' => [],
        ], $fresh->watch_providers);
        $this->assertEquals(now()->startOfSecond(), $fresh->watch_providers_synced_at);

        $this->assertEquals($item->updated_at->startOfSecond(), $fresh->updated_at);
        $this->assertEquals($item->last_synced_at->startOfSecond(), $fresh->last_synced_at);
        Http::assertSentCount(1);
    }

    public function test_sin_datos_para_espana_no_quedan_plataformas(): void
    {
        $item = $this->sync(['US' => ['link' => 'https://www.themoviedb.org/tv/1399-juego-de-tronos/watch?locale=US', 'buy' => [
            ['provider_id' => 2, 'provider_name' => 'Apple TV', 'logo_path' => '/apple.jpg', 'display_priority' => 4],
        ]]])->fresh();

        $this->assertSame([], $item->watch_providers);
        $this->assertTrue($item->watch_providers_synced_at->isToday());
    }

    public function test_si_tmdb_ya_no_tiene_el_titulo_se_vacian_y_sigue_activo(): void
    {
        $item = $this->sync([], 404)->fresh();

        $this->assertSame([], $item->watch_providers);
        $this->assertSame(Item::STATUS_ACTIVE, $item->status);
    }

    public function test_si_tmdb_falla_se_conservan(): void
    {
        Sleep::fake();

        try {
            $this->sync([], 500);
            $this->fail('El job tendría que fallar para reintentarse.');
        } catch (RequestException) {
            $this->assertEquals(self::SAVED, Item::query()->sole()->watch_providers);
        }
    }
}

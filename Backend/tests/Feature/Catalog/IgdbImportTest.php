<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\DownloadItemImagesJob;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemSource;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

/**
 * Importación de un videojuego de punta a punta (IGDB + descripción de Steam + Wikipedia/Wikidata).
 */
class IgdbImportTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, RefreshDatabase;

    private const SPANISH_TEXT = 'Desafía al dios de los muertos mientras te abres paso a golpes para salir del inframundo en este "roguelike" de los creadores de Bastion, Transistor y Pyre.';

    private const STEAM_URL = 'https://store.steampowered.com/app/1145360/';

    protected function setUp(): void
    {
        parent::setUp();

        // Tiempo congelado y sincronizado con las esperas: el límite de Steam avanza el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Bus::fake([DownloadItemImagesJob::class]);

        $this->createCategory('videojuegos', 'Videojuegos');
    }

    /** @param  string  $steam  idioma de la descripción de Steam: es o en */
    private function fakeGame(array $games, string $steam, Closure $wikidata): void
    {
        Http::fake([
            'id.twitch.tv/oauth2/token*' => $this->twitchToken(),
            'api.igdb.com/v4/games' => Http::response($games),
            'store.steampowered.com/api/appdetails*' => Http::response($this->fixture("catalog/steam/appdetails-1145360-{$steam}.json")),
            'www.wikidata.org/w/api.php*' => $wikidata,
            'es.wikipedia.org/api/rest_v1/page/summary/*' => Http::response($this->fixture('catalog/wikipedia/summary-hades-videojuego.json')),
        ]);
    }

    private function hades(): array
    {
        return $this->fixture('catalog/igdb/game-113112-hades.json');
    }

    private function hadesQid(): array
    {
        return ['haswbstatement:P5794=hades--1' => $this->fixture('catalog/wikidata/search-Q60745929.json')];
    }

    private function import(string $externalId = '113112'): void
    {
        ImportCatalogItemJob::dispatchSync('videojuegos', $externalId);
    }

    public function test_importa_un_juego_con_la_descripcion_de_steam_en_espanol(): void
    {
        $this->fakeGame($this->hades(), 'es', $this->wikidataSearches($this->hadesQid()));

        $this->import();

        $item = Item::query()->firstOrFail();
        $this->assertSame('Hades', $item->name);
        $this->assertSame(self::SPANISH_TEXT, $item->description);
        $this->assertSame('steam', $item->description_source);
        $this->assertSame(self::STEAM_URL, $item->description_url);
        $this->assertSame('Q60745929', $item->wikidata_id);
        $this->assertSame(['year' => 2020, 'genres' => ['Rol', "Hack and slash / Beat 'em up", 'Aventura', 'Indie', 'Roguelite'],
            'platforms' => ['PC', 'Nintendo Switch', 'PlayStation 5'], 'developers' => ['Supergiant Games']], $item->attributes);

        $igdb = $item->sources()->where('provider', 'igdb')->firstOrFail();
        $this->assertSame('113112', $igdb->external_id);
        $this->assertTrue($igdb->is_primary);
        $this->assertSame('https://www.igdb.com/games/hades--1', $igdb->url);
        $steam = $item->sources()->where('provider', 'steam')->firstOrFail();
        $this->assertSame('1145360', $steam->external_id);
        $this->assertFalse($steam->is_primary);
        $this->assertSame(self::STEAM_URL, $steam->url);
        $wikidata = $item->sources()->where('provider', 'wikidata')->firstOrFail();
        $this->assertSame('Q60745929', $wikidata->external_id);
        $this->assertFalse($wikidata->is_primary);

        $this->assertSame(0, $this->countRequests('wikipedia.org'));
        $this->assertSame(1, $this->countRequests('store.steampowered.com'));
        Bus::assertDispatched(DownloadItemImagesJob::class, fn ($job) => $job->itemId === $item->id && count($job->images) === 2);
    }

    public function test_steam_en_ingles_y_wikipedia_es_gana_wikipedia(): void
    {
        $this->fakeGame(
            $this->hades(),
            'en',
            $this->wikidataSearches($this->hadesQid(), $this->fixture('catalog/wikidata/Q60745929-eswiki.json')),
        );

        $this->import();

        $item = Item::query()->firstOrFail();
        $this->assertSame('wikipedia_es', $item->description_source);
        $this->assertSame('https://es.wikipedia.org/wiki/Hades_(videojuego)', $item->description_url);
        $this->assertStringNotContainsString('Defy the god', (string) $item->description);
        $this->assertSame(1, $this->countRequests('store.steampowered.com'));
    }

    public function test_juego_sin_appid_ni_descripcion_queda_sin_descripcion(): void
    {
        $this->fakeGame($this->fixture('catalog/igdb/game-119388-sin-steam.json'), 'es', $this->wikidataSearches());

        $this->import('119388');

        $item = Item::query()->firstOrFail();
        $this->assertNull($item->description);
        $this->assertNull($item->description_source);
        $this->assertLessThan((int) config('catalog.min_quality_for_discovery'), $item->quality_score);
        $this->assertSame(0, $item->sources()->where('provider', 'steam')->count());
        $this->assertSame(0, $this->countRequests('store.steampowered.com'));
    }

    public function test_un_404_de_igdb_desactiva_el_item(): void
    {
        $item = $this->createItem(Category::query()->where('slug', 'videojuegos')->firstOrFail(), ['name' => 'Hades']);
        $item->sources()->create(['provider' => 'igdb', 'external_id' => '113112', 'url' => 'https://www.igdb.com/games/hades--1', 'is_primary' => true]);
        $this->fakeGame([], 'es', $this->wikidataSearches());

        $this->import();

        $item = Item::withTrashed()->findOrFail($item->id);
        $this->assertSame(Item::STATUS_INACTIVE, $item->status);
        $this->assertFalse($item->trashed());
        $this->assertSame(0, $this->countRequests('store.steampowered.com'));
    }

    public function test_reimportar_no_duplica_las_fuentes_y_encola_las_imagenes_con_el_tamano_nuevo(): void
    {
        $this->fakeGame($this->hades(), 'es', $this->wikidataSearches($this->hadesQid()));

        $this->import();
        $this->import();

        $this->assertSame(1, Item::query()->count());
        $this->assertSame(1, ItemSource::query()->where('provider', 'steam')->count());
        $this->assertSame(3, ItemSource::query()->count());
        Bus::assertDispatched(DownloadItemImagesJob::class, 2);
        Bus::assertDispatched(DownloadItemImagesJob::class, function ($job) {
            $poster = $job->images[0];

            return str_contains($poster['url'], '/t_1080p/')
                && $poster['role'] === 'poster'
                && $poster['license'] === '© titular de derechos';
        });
    }
}

<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\SyncPersonJob;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCredit;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesPeople;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

class SyncPeopleCommandTest extends TestCase
{
    use CreatesItems, CreatesPeople, FakesCatalogSources, RefreshDatabase;

    private Category $peliculas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->peliculas = $this->createCategory();
    }

    private function tmdbItem(string $externalId, array $attrs = []): Item
    {
        $item = $this->createItem($this->peliculas, $attrs);
        $item->sources()->create(['provider' => 'tmdb', 'external_id' => $externalId, 'is_primary' => true]);

        return $item;
    }

    /** Sincroniza a Keanu Reeves, que aún no tiene ficha, con la respuesta de TMDB. */
    private function sync(array $overrides = [], array $fakes = [], array $attrs = []): ?Person
    {
        Http::fake(['api.themoviedb.org/3/person/6384*' => Http::response([
            'id' => 6384,
            'name' => 'Keanu Reeves',
            'biography' => 'Keanu Charles Reeves es un actor canadiense.',
            'birthday' => '1964-09-02',
            'deathday' => null,
            'place_of_birth' => 'Beirut, Lebanon',
            'profile_path' => '/keanu.jpg',
            'external_ids' => ['wikidata_id' => 'Q190050'],
            'combined_credits' => ['cast' => [], 'crew' => []],
            ...$overrides,
        ]), ...$fakes]);
        $person = $this->createPerson(6384, attrs: ['slug' => null, 'profile_synced_at' => null, ...$attrs]);

        SyncPersonJob::dispatchSync($person->id);

        return $person->fresh();
    }

    /** @return list<array{0: string, 1: string, 2: ?int}> */
    private function credits(Person $person): array
    {
        return $person->credits()->orderBy('role')->orderBy('item_id')->get()
            ->map(fn (ItemCredit $credit) => [$credit->item_id, $credit->role, $credit->position])
            ->all();
    }

    public function test_encola_a_quien_tiene_dos_titulos_visibles_y_no_tiene_ficha_o_la_tiene_antigua(): void
    {
        [$a, $b] = [$this->tmdbItem('movie:1'), $this->tmdbItem('movie:2')];
        $hidden = $this->tmdbItem('movie:3', ['status' => Item::STATUS_INACTIVE]);
        $missing = $this->createPerson(1, [$a, $b], ['profile_synced_at' => null]);
        $expired = $this->createPerson(2, [$a, $b], ['profile_synced_at' => now()->subDays(151)]);
        $this->createPerson(3, [$a, $b], ['profile_synced_at' => now()->subDays(149)]);
        $this->createPerson(4, [$a, $hidden], ['profile_synced_at' => null]);
        // Dos papeles en un solo título no son dos títulos.
        $this->addCredit($a, $this->createPerson(5, [$a], ['profile_synced_at' => null]), 'director');
        Queue::fake();

        $this->artisan('catalog:sync-people')->assertSuccessful();

        Queue::assertPushedOn('catalog', SyncPersonJob::class);
        // Primero la que caduca.
        $this->assertSame([$expired->id, $missing->id], Queue::pushed(SyncPersonJob::class)->pluck('personId')->all());
    }

    public function test_guarda_la_ficha_en_espanol_con_una_sola_peticion(): void
    {
        $this->createPerson(1, attrs: ['slug' => 'keanu-reeves']);

        $person = $this->sync();

        $this->assertSame('Keanu Reeves', $person->name);
        $this->assertSame('keanu-reeves-2', $person->slug);
        $this->assertSame('Keanu Charles Reeves es un actor canadiense.', $person->biography);
        $this->assertSame('tmdb', $person->biography_source);
        $this->assertSame('https://www.themoviedb.org/person/6384', $person->biography_url);
        $this->assertSame('1964-09-02', $person->birthday->toDateString());
        $this->assertNull($person->deathday);
        $this->assertSame('Beirut, Lebanon', $person->place_of_birth);
        $this->assertSame([
            'thumb' => 'https://image.tmdb.org/t/p/w185/keanu.jpg',
            'large' => 'https://image.tmdb.org/t/p/h632/keanu.jpg',
        ], $person->photo());
        $this->assertNotNull($person->profile_synced_at);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['language'] === 'es-ES'
            && $request['append_to_response'] === 'combined_credits,external_ids');
    }

    public function test_al_refrescar_conserva_el_slug_aunque_cambie_el_nombre(): void
    {
        $person = $this->sync(attrs: ['slug' => 'nombre-antiguo', 'profile_synced_at' => now()->subDays(151)]);

        $this->assertSame('Keanu Reeves', $person->name);
        $this->assertSame('nombre-antiguo', $person->slug);
        $this->assertTrue($person->profile_synced_at->isToday());
    }

    public function test_sin_biografia_en_tmdb_usa_la_de_wikipedia_en_espanol(): void
    {
        $person = $this->sync(['biography' => ''], [
            'www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/Q190050-eswiki.json')),
            'es.wikipedia.org/api/rest_v1/page/summary/*' => Http::response($this->fixture('catalog/wikipedia/summary-el-club-de-la-lucha.json')),
        ]);

        $this->assertStringStartsWith('El club de la lucha es una película', $person->biography);
        $this->assertSame('wikipedia_es', $person->biography_source);
        $this->assertSame('https://es.wikipedia.org/wiki/El_club_de_la_lucha', $person->biography_url);
    }

    public function test_sin_articulo_en_wikipedia_en_espanol_no_hay_biografia(): void
    {
        $person = $this->sync(['biography' => ''], [
            'www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/Q190050-sin-eswiki.json')),
        ]);

        $this->assertNull($person->biography);
        $this->assertNull($person->biography_source);
        $this->assertNull($person->biography_url);
        $this->assertNotNull($person->profile_synced_at);
    }

    public function test_si_wikidata_falla_se_conserva_la_biografia_de_wikipedia(): void
    {
        Sleep::fake();

        $person = $this->sync(['biography' => ''], ['www.wikidata.org/w/api.php*' => Http::response([], 500)], [
            'biography' => 'De Wikipedia.', 'biography_source' => 'wikipedia_es', 'biography_url' => 'https://es.wikipedia.org/wiki/Keanu_Reeves',
        ]);

        $this->assertSame('De Wikipedia.', $person->biography);
        $this->assertSame('wikipedia_es', $person->biography_source);
    }

    public function test_completa_sus_titulos_del_catalogo_con_sus_creditos(): void
    {
        $matrix = $this->tmdbItem('movie:603');
        $series = $this->tmdbItem('tv:603');
        $old = $this->tmdbItem('movie:9');
        $person = $this->createPerson(6384);
        $this->addCredit($matrix, $person, position: 0, character: 'Neo');
        $this->addCredit($old, $person, position: null);
        Http::fake(['api.themoviedb.org/3/person/6384*' => Http::response(['id' => 6384, 'name' => 'Keanu Reeves', 'combined_credits' => [
            'cast' => [
                ['id' => 603, 'media_type' => 'movie', 'character' => 'Neo'],
                ['id' => 999, 'media_type' => 'movie', 'character' => 'Fuera del catálogo'],
            ],
            'crew' => [
                ['id' => 603, 'media_type' => 'movie', 'job' => 'Director'],
                ['id' => 603, 'media_type' => 'movie', 'job' => 'Producer'],
                ['id' => 603, 'media_type' => 'tv', 'job' => 'Creator'],
                ['id' => 603, 'media_type' => 'tv', 'job' => 'Director'],
            ],
        ]])]);

        SyncPersonJob::dispatchSync($person->id);

        // El del reparto de la ficha no cambia, el que ya no está en TMDB se va y los nuevos entran sin posición.
        $this->assertSame([
            [$matrix->id, 'cast', 0],
            [$series->id, 'creator', null],
            [$matrix->id, 'director', null],
        ], $this->credits($person));
        $this->assertSame('Neo', $person->credits()->where('role', 'cast')->value('character'));
    }

    public function test_si_tmdb_ya_no_la_tiene_se_borra_con_sus_relaciones(): void
    {
        $person = $this->createPerson(6384, [$this->tmdbItem('movie:603')]);
        Http::fake(['api.themoviedb.org/3/person/6384*' => Http::response($this->fixture('catalog/tmdb/not-found.json'), 404)]);

        SyncPersonJob::dispatchSync($person->id);

        $this->assertDatabaseEmpty('people');
        $this->assertDatabaseEmpty('item_credits');
    }
}

<?php

namespace Tests\Unit\Catalog\Providers;

use App\Catalog\Clients\SourceBusyException;
use App\Catalog\Providers\MusicBrainzAlbumProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

class MusicBrainzAlbumProviderTest extends TestCase
{
    use FakesCatalogSources;

    private const MBID = '760dd50e-70a3-38b9-8491-14497d2a59a1';

    protected function setUp(): void
    {
        parent::setUp();

        // Tiempo congelado y sincronizado con las esperas: los límites avanzan el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
    }

    private function provider(): MusicBrainzAlbumProvider
    {
        return app(MusicBrainzAlbumProvider::class);
    }

    /** @param  array<string, mixed>  $overrides  Campos que cambian en la ficha de «La ley innata» */
    private function fakeAlbum(array $overrides): void
    {
        $album = [...$this->fixture('catalog/musicbrainz/release-group-la-ley-innata.json'), ...$overrides];

        Http::fake($this->albumSources(['musicbrainz.org/ws/2/release-group/*' => Http::response($album)]));
    }

    public function test_key_y_recognizes(): void
    {
        $this->assertSame('musicbrainz', $this->provider()->key());
        $this->assertTrue($this->provider()->recognizes(self::MBID));
        $this->assertFalse($this->provider()->recognizes('Q3312384'));
        $this->assertFalse($this->provider()->recognizes(self::MBID.'/x'));
    }

    public function test_fetch_reune_la_ficha_de_todas_las_fuentes(): void
    {
        Http::fake($this->albumSources());

        $data = $this->provider()->fetch(self::MBID);

        $this->assertSame('musica', $data->categorySlug);
        $this->assertSame(self::MBID, $data->externalId);
        $this->assertSame('La ley innata', $data->name);
        $this->assertSame('2008-09-09', $data->releasedAt);
        $this->assertSame(['year' => 2008, 'genres' => ['Rock'], 'kind' => 'Estudio', 'artist' => 'Extremoduro'], $data->attributes);
        $this->assertSame([], $data->people);
        $this->assertEquals(502, $data->popularity);
        $this->assertSame('Q3312384', $data->wikidataId);
        $this->assertSame('https://musicbrainz.org/release-group/'.self::MBID, $data->sourceUrl);
        $this->assertSame([[
            'url' => 'https://coverartarchive.org/release-group/'.self::MBID.'/front-500',
            'role' => 'poster',
            'license' => '© titular de derechos',
            'author' => null,
            'source_url' => 'https://musicbrainz.org/release-group/'.self::MBID,
        ]], $data->images);
        Http::assertSent(fn (Request $request) => ($request['srsearch'] ?? null) === 'haswbstatement:P436='.self::MBID);
    }

    /** Las demás fuentes solo conocen el identificador nuevo; con el antiguo, un refresco borraría sus datos. */
    public function test_un_identificador_fusionado_conserva_los_datos_de_las_demas_fuentes(): void
    {
        $merged = '00000000-0000-4000-8000-000000000001';
        $sources = $this->albumSources();
        Http::fake([
            ...$sources,
            'www.wikidata.org/w/api.php*' => fn (Request $request) => ($request['list'] ?? null) === 'search' && ! str_ends_with($request['srsearch'], self::MBID)
                ? Http::response($this->fixture('catalog/wikidata/search-sin-resultados.json'))
                : $sources['www.wikidata.org/w/api.php*']($request),
        ]);

        $data = $this->provider()->fetch($merged);

        $this->assertSame($merged, $data->externalId);
        $this->assertSame('Q3312384', $data->wikidataId);
        $this->assertSame(['Rock'], $data->attributes['genres']);
        $this->assertEquals(502, $data->popularity);
        $this->assertSame('https://coverartarchive.org/release-group/'.self::MBID.'/front-500', $data->images[0]['url']);
    }

    #[TestWith([['Live'], 'Directo'])]
    #[TestWith([['Compilation'], 'Recopilatorio'])]
    #[TestWith([['Live', 'Soundtrack'], 'Banda sonora'])]
    #[TestWith([['Mixtape/Street'], 'Estudio'])]
    #[TestWith([['Remix'], null])]
    public function test_el_tipo_sale_de_los_secondary_types(array $types, ?string $kind): void
    {
        $this->fakeAlbum(['secondary-types' => $types]);

        $this->assertSame($kind, $this->provider()->fetch(self::MBID)->attributes['kind'] ?? null);
    }

    /**
     * @param  list<string>  $labels
     * @param  list<string>  $groups
     */
    #[TestWith([['rap metal', 'nu metal', 'rock alternativo'], ['Rock', 'Metal', 'Hip hop']])]
    #[TestWith([['rhythm and blues'], ['R&B y soul']])]
    #[TestWith([['rumba flamenca'], ['Flamenco']])]
    #[TestWith([['Electropop', 'synth pop'], ['Pop', 'Electrónica']])]
    #[TestWith([['g-funk'], ['Hip hop']])]
    #[TestWith([['spoken word'], null])]
    public function test_agrupa_los_generos_de_wikidata_en_una_lista_corta(array $labels, ?array $groups): void
    {
        $qids = array_map(fn (int $i) => 'Q'.($i + 1), array_keys($labels));
        Http::fake($this->albumSources(genres: array_combine($qids, $labels)));

        $this->assertSame($groups, $this->provider()->fetch(self::MBID)->attributes['genres'] ?? null);
    }

    public function test_una_fecha_con_solo_el_ano_deja_el_ano_y_no_la_fecha(): void
    {
        $this->fakeAlbum(['first-release-date' => '1999']);

        $data = $this->provider()->fetch(self::MBID);

        $this->assertNull($data->releasedAt);
        $this->assertSame(1999, $data->attributes['year']);
    }

    public function test_un_album_de_varios_artistas_los_junta_como_en_la_portada(): void
    {
        $this->fakeAlbum(['artist-credit' => [['name' => 'Estopa', 'joinphrase' => ' & '], ['name' => 'Rosario', 'joinphrase' => '']]]);

        $this->assertSame('Estopa & Rosario', $this->provider()->fetch(self::MBID)->attributes['artist']);
    }

    #[TestWith(['Single'])]
    #[TestWith(['EP'])]
    #[TestWith([null])]
    public function test_lo_que_no_es_un_album_devuelve_null(?string $type): void
    {
        $this->fakeAlbum(['primary-type' => $type]);

        $this->assertNull($this->provider()->fetch(self::MBID));
        Http::assertSentCount(1);
    }

    public function test_sin_entidad_de_wikidata_ni_portada_ni_oyentes_la_ficha_es_valida(): void
    {
        Http::fake($this->albumSources([
            'www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/search-sin-resultados.json')),
            'api.listenbrainz.org/*' => Http::response([['release_group_mbid' => self::MBID, 'total_user_count' => null]]),
            'coverartarchive.org/*' => Http::response('', 404),
        ]));

        $data = $this->provider()->fetch(self::MBID);

        $this->assertNull($data->wikidataId);
        $this->assertArrayNotHasKey('genres', $data->attributes);
        $this->assertEquals(0, $data->popularity);
        $this->assertSame([], $data->images);
    }

    /** Seguir sin ese dato borraría en un refresco lo que el álbum ya tenía. */
    #[TestWith(['musicbrainz.org/ws/2/release-group/*', SourceBusyException::class])]
    #[TestWith(['api.listenbrainz.org/*', RequestException::class])]
    #[TestWith(['coverartarchive.org/*', RequestException::class])]
    #[TestWith(['www.wikidata.org/w/api.php*', RequestException::class])]
    public function test_el_fallo_de_cualquier_fuente_llega_al_job(string $source, string $exception): void
    {
        Http::fake($this->albumSources([$source => Http::response('', 503)]));

        $this->expectException($exception);

        $this->provider()->fetch(self::MBID);
    }

    public function test_fetch_rechaza_un_id_que_no_es_un_mbid(): void
    {
        Http::fake();

        $this->assertThrows(fn () => $this->provider()->fetch('Q3312384'), InvalidArgumentException::class);
        Http::assertNothingSent();
    }

    public function test_search_devuelve_candidatos_parciales_con_una_sola_peticion(): void
    {
        Http::fake(['musicbrainz.org/ws/2/release-group?*' => Http::response($this->fixture('catalog/musicbrainz/search-la-ley-innata.json'))]);

        $results = $this->provider()->search('extremoduro la ley innata');

        $this->assertSame(['La ley innata', 'Extremoduro', 'La ley de la ley'], array_column($results, 'name'));
        $this->assertSame(['year' => 1999, 'kind' => 'Recopilatorio', 'artist' => 'Extremoduro'], $results[1]->attributes);
        Http::assertSentCount(1);
    }

    public function test_fetch_new_ordena_por_oyentes_con_un_corte_menor_para_espana_y_latinoamerica(): void
    {
        config(['catalog.albums.min_listeners' => 1000, 'catalog.albums.min_listeners_spain_latam' => 100]);
        // Álbum => [entidad de Wikidata, oyentes]
        $albums = [
            '00000000-0000-4000-8000-000000000001' => ['Q1', 1000],
            '00000000-0000-4000-8000-000000000002' => ['Q2', 999],
            '00000000-0000-4000-8000-000000000003' => ['Q3', 100], // hispano
            '00000000-0000-4000-8000-000000000004' => ['Q4', 99], // hispano
            '00000000-0000-4000-8000-000000000005' => ['Q5', 5000],
            '00000000-0000-4000-8000-000000000006' => ['Q5', 7000], // el mismo álbum con otro identificador
            'no-es-un-mbid' => ['Q6', 9000],
        ];
        $item = fn (string $qid) => ['type' => 'uri', 'value' => "http://www.wikidata.org/entity/{$qid}"];
        Http::fake([
            'query.wikidata.org/sparql*' => fn (Request $request) => Http::response(['results' => ['bindings' => match (true) {
                str_contains($request['query'], 'wdt:P436') => array_map(
                    fn (string $mbid) => ['item' => $item($albums[$mbid][0]), 'mbid' => ['type' => 'literal', 'value' => $mbid]],
                    array_keys($albums),
                ),
                str_contains($request['query'], 'wd:Q29 ') => [['item' => $item('Q3')]],
                str_contains($request['query'], 'wd:Q414 ') => [['item' => $item('Q4')]],
                default => [],
            }]]),
            'api.listenbrainz.org/*' => fn (Request $request) => Http::response(array_map(
                fn (string $mbid) => ['release_group_mbid' => $mbid, 'total_user_count' => $albums[$mbid][1]],
                $request['release_group_mbids'],
            )),
        ]);

        $this->assertSame([
            '00000000-0000-4000-8000-000000000006',
            '00000000-0000-4000-8000-000000000001',
            '00000000-0000-4000-8000-000000000003',
        ], [...$this->provider()->fetchNew()]);
    }
}

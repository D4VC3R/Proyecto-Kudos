<?php

namespace Tests\Unit\Catalog\Clients;

use App\Catalog\Clients\WikidataClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use Tests\Concerns\LoadsFixtures;
use Tests\TestCase;

class WikidataClientTest extends TestCase
{
    use LoadsFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake(); // anula las esperas de los reintentos y del RateLimiter
    }

    /** @return array<string, mixed> */
    private function matrixEntity(): array
    {
        return ['entities' => ['Q83495' => [
            'id' => 'Q83495',
            'sitelinks' => ['eswiki' => ['site' => 'eswiki', 'title' => 'Matrix']],
        ]]];
    }

    public function test_get_entity_envia_el_user_agent_y_devuelve_la_entidad(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response($this->matrixEntity())]);

        $entity = app(WikidataClient::class)->getEntity('q83495');

        $this->assertSame('Matrix', $entity['sitelinks']['eswiki']['title']);
        Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)')
            && $request['action'] === 'wbgetentities'
            && $request['ids'] === 'Q83495'
            && $request['languages'] === 'es|mul|en');
    }

    public function test_get_entity_devuelve_null_si_la_entidad_no_existe(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response([
            'entities' => ['Q999999999' => ['id' => 'Q999999999', 'missing' => '']],
        ])]);

        $this->assertNull(app(WikidataClient::class)->getEntity('Q999999999'));
    }

    public function test_get_entity_rechaza_un_qid_mal_formado(): void
    {
        Http::fake();

        $this->assertThrows(
            fn () => app(WikidataClient::class)->getEntity('tt0133093'),
            InvalidArgumentException::class,
        );

        Http::assertNothingSent();
    }

    public function test_get_entity_reintenta_ante_un_429(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::sequence()
            ->push([], 429)
            ->push($this->matrixEntity()),
        ]);

        $entity = app(WikidataClient::class)->getEntity('Q83495');

        $this->assertSame('Q83495', $entity['id']);
        Http::assertSentCount(2);
    }

    public function test_get_entity_no_reintenta_ante_un_404(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response([], 404)]);

        $this->assertNull(app(WikidataClient::class)->getEntity('Q83495'));
        Http::assertSentCount(1);
    }

    public function test_sparql_devuelve_las_filas_y_envia_el_user_agent(): void
    {
        $sparql = 'SELECT ?item WHERE { ?item wdt:P4947 "603" }';
        Http::fake(['query.wikidata.org/sparql*' => Http::response([
            'head' => ['vars' => ['item']],
            'results' => ['bindings' => [
                ['item' => ['type' => 'uri', 'value' => 'http://www.wikidata.org/entity/Q83495']],
            ]],
        ])]);

        $rows = app(WikidataClient::class)->sparql($sparql);

        $this->assertCount(1, $rows);
        $this->assertSame('http://www.wikidata.org/entity/Q83495', $rows[0]['item']['value']);
        Http::assertSent(function (Request $request) use ($sparql) {
            return $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)')
                && $request->hasHeader('Accept', 'application/sparql-results+json')
                && $request['query'] === $sparql;
        });
    }

    public function test_find_by_statement_devuelve_el_qid_del_unico_resultado(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/search-Q60745929.json'))]);

        $qid = app(WikidataClient::class)->findByStatement('P5794', 'hades--1');

        $this->assertSame('Q60745929', $qid);
        Http::assertSent(fn (Request $request) => $request['action'] === 'query'
            && $request['list'] === 'search'
            && $request['srsearch'] === 'haswbstatement:P5794=hades--1'
            && $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)'));
    }

    public function test_find_by_statement_sin_resultados_devuelve_null(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/search-sin-resultados.json'))]);

        $this->assertNull(app(WikidataClient::class)->findByStatement('P1733', '1145360'));
    }

    public function test_find_by_statement_con_varios_resultados_devuelve_null(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/search-dos-resultados.json'))]);

        $this->assertNull(app(WikidataClient::class)->findByStatement('P1733', '1145360'));
    }

    public function test_find_by_statement_con_un_valor_no_admitido_no_hace_peticiones(): void
    {
        Http::fake();

        $client = app(WikidataClient::class);

        $this->assertNull($client->findByStatement('P5794', 'a b'));
        $this->assertNull($client->findByStatement('P5794', 'x"y'));
        Http::assertNothingSent();
    }

    public function test_find_by_statement_rechaza_una_propiedad_mal_formada(): void
    {
        Http::fake();

        $this->assertThrows(
            fn () => app(WikidataClient::class)->findByStatement('5794', 'hades'),
            InvalidArgumentException::class,
        );
        Http::assertNothingSent();
    }

    public function test_labels_devuelve_las_etiquetas_en_espanol(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/labels-Q29.json'))]);

        $this->assertSame(['Q29' => 'España'], app(WikidataClient::class)->labels(['Q29']));
        Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)')
            && $request['action'] === 'wbgetentities'
            && $request['ids'] === 'Q29'
            && $request['props'] === 'labels'
            && $request['languages'] === 'es|mul|en');
    }

    public function test_labels_usa_mul_y_despues_en_y_null_si_la_entidad_no_existe(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response(['entities' => [
            'Q29' => ['id' => 'Q29', 'labels' => ['en' => ['language' => 'en', 'value' => 'Spain']]],
            'Q45' => ['id' => 'Q45', 'labels' => [
                'mul' => ['language' => 'mul', 'value' => 'Portugal (mul)'],
                'en' => ['language' => 'en', 'value' => 'Portugal'],
            ]],
            'Q999999999' => ['id' => 'Q999999999', 'missing' => ''],
        ]])]);

        $this->assertSame(
            ['Q29' => 'Spain', 'Q45' => 'Portugal (mul)', 'Q999999999' => null],
            app(WikidataClient::class)->labels(['Q29', 'Q45', 'Q999999999']),
        );
    }

    public function test_labels_pide_las_entidades_en_lotes_de_50(): void
    {
        Http::fake(['www.wikidata.org/w/api.php*' => Http::response(['entities' => []])]);

        app(WikidataClient::class)->labels(array_map(fn (int $number) => "Q{$number}", range(1, 51)));

        $this->assertSame([50, 1], Http::recorded()->map(fn (array $pair) => count(explode('|', $pair[0]['ids'])))->all());
    }

    public function test_labels_rechaza_un_qid_mal_formado(): void
    {
        Http::fake();

        $this->assertThrows(
            fn () => app(WikidataClient::class)->labels(['Q29', 'tt0133093']),
            InvalidArgumentException::class,
        );

        Http::assertNothingSent();
    }
}

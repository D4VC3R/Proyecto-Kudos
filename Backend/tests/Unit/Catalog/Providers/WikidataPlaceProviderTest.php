<?php

namespace Tests\Unit\Catalog\Providers;

use App\Catalog\Providers\WikidataPlaceProvider;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

class WikidataPlaceProviderTest extends TestCase
{
    use FakesCatalogSources;

    private const WIKIDATA = 'www.wikidata.org/w/api.php*';

    private const SPARQL = 'query.wikidata.org/sparql*';

    private const COMMONS = 'commons.wikimedia.org/w/api.php*';

    protected function setUp(): void
    {
        parent::setUp();

        // Tiempo congelado y sincronizado con las esperas: el límite de Wikimedia avanza el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
    }

    private function provider(): WikidataPlaceProvider
    {
        return app(WikidataPlaceProvider::class);
    }

    private function fakeMadrid(string $commons = 'imageinfo-con-licencia', string $entity = 'Q2807-madrid', string $spain = 'Q29-espana'): void
    {
        Http::fake([
            self::WIKIDATA => $this->wikidataEntities(['Q2807' => $entity, 'Q29' => $spain]),
            // La región de una ciudad (consulta con wdt:P131).
            self::SPARQL => Http::response($this->fixture('catalog/wikidata/sparql-region-Q2807.json')),
            self::COMMONS => Http::response($this->fixture("catalog/commons/{$commons}.json")),
        ]);
    }

    /** @return Collection<int, string> las consultas SPARQL enviadas */
    private function sparqlQueries(): Collection
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'query.wikidata.org'))
            ->map(fn (array $pair) => $pair[0]['query'])
            ->values();
    }

    public function test_key_y_recognizes(): void
    {
        $this->assertSame('wikidata', $this->provider()->key());
        $this->assertTrue($this->provider()->recognizes('Q2807'));
        $this->assertFalse($this->provider()->recognizes('movie:603'));
        $this->assertFalse($this->provider()->recognizes('2807'));
        $this->assertFalse($this->provider()->recognizes('q2807'));
    }

    public function test_fetch_mapea_una_ciudad(): void
    {
        $this->fakeMadrid();

        $data = $this->provider()->fetch('Q2807');

        $this->assertSame('wikidata', $data->provider);
        $this->assertSame('Q2807', $data->externalId);
        $this->assertSame('Q2807', $data->wikidataId);
        $this->assertSame('destinos', $data->categorySlug);
        $this->assertSame('Madrid', $data->name);
        $this->assertSame([
            'kind' => 'ciudad',
            'region' => 'Comunidad de Madrid',
            'country' => 'España',
            'population' => 3332035,
            'coordinates' => ['lat' => 40.416944, 'lng' => -3.703333],
        ], $data->attributes);
        $this->assertSame(3332035.0, $data->popularity);
        $this->assertSame('https://www.wikidata.org/wiki/Q2807', $data->sourceUrl);
        $this->assertNull($data->description);
        $this->assertSame([[
            'url' => 'https://commons.wikimedia.org/wiki/Special:FilePath/Madrid_-_Palacio_Real.jpg?width=1280',
            'role' => 'poster',
            'license' => 'CC BY-SA 4.0',
            'author' => 'Ejemplo & otros',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Madrid_-_Palacio_Real.jpg',
        ]], $data->images);
    }

    public function test_commons_name_es_la_categoria_de_commons_o_la_etiqueta_en_ingles(): void
    {
        $this->fakeMadrid();

        $this->assertSame('Madrid', $this->provider()->commonsName('Q2807'));
        $this->assertSame('Spain', $this->provider()->commonsName('Q29')); // sin P373
    }

    public function test_fetch_elige_la_poblacion_preferida_y_si_no_la_mas_reciente(): void
    {
        $this->fakeMadrid();

        $this->assertSame(3332035, $this->provider()->fetch('Q2807')->attributes['population']);
        $this->assertSame(48085361, $this->provider()->fetch('Q29')->attributes['population']);
    }

    public function test_fetch_mapea_un_pais_sin_repetir_su_pais(): void
    {
        $this->fakeMadrid();

        $data = $this->provider()->fetch('Q29');

        $this->assertSame('España', $data->name);
        $this->assertSame('país', $data->attributes['kind']);
        $this->assertArrayNotHasKey('country', $data->attributes);
        $this->assertCount(0, Http::recorded(fn (Request $request) => ($request['props'] ?? null) === 'labels'));
    }

    public function test_cachea_la_etiqueta_del_pais(): void
    {
        $this->fakeMadrid();

        $this->provider()->fetch('Q2807');
        $this->provider()->fetch('Q2807');

        $labelRequests = Http::recorded(fn (Request $request) => ($request['props'] ?? null) === 'labels');
        $this->assertCount(1, $labelRequests);
    }

    public function test_la_etiqueta_del_pais_usa_mul_y_en_si_no_hay_es(): void
    {
        Http::fake([
            self::WIKIDATA => $this->wikidataEntities(['Q2807' => 'Q2807-madrid'], 'labels-Q29-sin-es'),
            self::SPARQL => Http::response($this->fixture('catalog/wikidata/sparql-region-Q2807.json')),
            self::COMMONS => Http::response($this->fixture('catalog/commons/imageinfo-con-licencia.json')),
        ]);

        $this->assertSame('Spain', $this->provider()->fetch('Q2807')->attributes['country']);
    }

    public function test_fetch_devuelve_null_si_la_entidad_no_existe(): void
    {
        Http::fake([self::WIKIDATA => Http::response(['entities' => ['Q2807' => ['id' => 'Q2807', 'missing' => '']]])]);

        $this->assertNull($this->provider()->fetch('Q2807'));
    }

    public function test_fetch_rechaza_un_external_id_que_no_es_un_qid(): void
    {
        Http::fake();

        $this->assertThrows(fn () => $this->provider()->fetch('movie:603'), InvalidArgumentException::class);

        Http::assertNothingSent();
    }

    #[TestWith(['imageinfo-sin-autor'])]
    #[TestWith(['imageinfo-sin-licencia'])]
    public function test_una_foto_sin_autor_o_sin_licencia_no_se_guarda(string $commons): void
    {
        Log::spy();
        $this->fakeMadrid($commons);

        $data = $this->provider()->fetch('Q2807');

        $this->assertSame([], $data->images);
        $this->assertSame('Madrid', $data->name);
        $this->assertSame('ciudad', $data->attributes['kind']);
        $this->assertLogged('no tiene licencia o autor');
    }

    public function test_una_foto_que_no_existe_en_commons_no_se_guarda(): void
    {
        Log::spy();
        $this->fakeMadrid('imageinfo-no-existe');

        $data = $this->provider()->fetch('Q2807');

        $this->assertSame([], $data->images);
        $this->assertSame('Madrid', $data->name);
        $this->assertLogged('la foto de Commons no existe', level: 'info');
    }

    public function test_sin_p18_no_pide_nada_a_commons(): void
    {
        $this->fakeMadrid(entity: 'Q2807-madrid-sin-foto');

        $data = $this->provider()->fetch('Q2807');

        $this->assertSame([], $data->images);
        $this->assertSame(0, $this->countRequests('commons.wikimedia.org'));
    }

    public function test_si_commons_falla_lanza_la_excepcion(): void
    {
        Http::fake([
            self::WIKIDATA => $this->wikidataEntities(['Q2807' => 'Q2807-madrid']),
            self::SPARQL => Http::response($this->fixture('catalog/wikidata/sparql-region-Q2807.json')),
            self::COMMONS => Http::response([], 500),
        ]);

        $this->assertThrows(fn () => $this->provider()->fetch('Q2807'), RequestException::class);
    }

    public function test_search_devuelve_vacio_sin_peticiones(): void
    {
        Http::fake();

        $this->assertSame([], $this->provider()->search('madrid'));

        Http::assertNothingSent();
    }

    public function test_fetch_new_empieza_por_espana_y_sigue_pais_a_pais(): void
    {
        Http::fake([self::SPARQL => $this->sparql()]);

        $items = iterator_to_array($this->provider()->fetchNew(), false);

        $this->assertSame(['Q29', 'Q2807', 'Q5836', 'Q1492', 'Q142', 'Q90'], $items);
    }

    public function test_fetch_new_respeta_el_limite_y_no_hace_consultas_de_mas(): void
    {
        Http::fake([self::SPARQL => $this->sparql()]);

        $items = LazyCollection::make(fn () => $this->provider()->fetchNew())->take(2)->all();

        $this->assertSame(['Q29', 'Q2807'], $items);
        $this->assertSame(2, $this->countRequests('query.wikidata.org')); // países y capitales; no las ciudades de España
    }

    public function test_fetch_new_sigue_si_falla_la_consulta_de_un_pais_y_deja_un_error(): void
    {
        Log::spy();
        Http::fake([self::SPARQL => $this->sparql(failCountry: 'Q142')]);

        $items = iterator_to_array($this->provider()->fetchNew(), false);

        $this->assertSame(['Q29', 'Q2807', 'Q5836', 'Q1492', 'Q142'], $items);
        $this->assertLogged('falló una consulta SPARQL', ['country' => 'Q142']);
        $this->assertLogged('no se pudieron listar', ['countries' => ['Q142']], level: 'error');
    }

    public function test_fetch_new_repite_al_final_la_consulta_de_un_pais_que_fallo(): void
    {
        config(['catalog.http.retry_times' => 1]); // un solo intento por petición: el fallo llega al proveedor
        $calls = 0;
        $sparql = $this->sparql();
        Http::fake([self::SPARQL => function (Request $request) use (&$calls, $sparql) {
            if (str_contains($request['query'] ?? '', 'wdt:P17 wd:Q142') && $calls++ === 0) {
                return Http::response([], 504);
            }

            return $sparql($request);
        }]);

        $items = iterator_to_array($this->provider()->fetchNew(), false);

        $this->assertSame(['Q29', 'Q2807', 'Q5836', 'Q1492', 'Q142', 'Q90'], $items);
        $this->assertSame(2, $calls); // falló una vez y se repitió al final
        Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 60);
    }

    public function test_fetch_new_pausa_tras_cada_consulta_de_ciudades(): void
    {
        Http::fake([self::SPARQL => $this->sparql()]);

        iterator_to_array($this->provider()->fetchNew(), false);

        // Capitales y ciudades de España, y ciudades de Francia; la de países no lleva pausa.
        Sleep::assertSleptTimes(3);
    }

    public function test_recorre_los_paises_sin_foto_y_el_p17_de_paises_bajos(): void
    {
        $sparql = $this->sparql();
        Http::fake([self::SPARQL => function (Request $request) use ($sparql) {
            if (str_contains($request['query'] ?? '', 'wd:Q3624078')) {
                return Http::response($this->fixture('catalog/wikidata/sparql-paises-casos-especiales.json'));
            }

            return $sparql($request);
        }]);

        $items = iterator_to_array($this->provider()->fetchNew(), false);

        // Argentina (sin P18) no entra, pero Buenos Aires sí; Ámsterdam sale de P17 = Q55, no de Q29999.
        $this->assertSame(
            ['Q29', 'Q2807', 'Q5836', 'Q1492', 'Q142', 'Q90', 'Q1486', 'Q29999', 'Q727'],
            $items,
        );
    }

    public function test_las_consultas_sparql_aplican_el_alcance(): void
    {
        Http::fake([self::SPARQL => $this->sparql()]);

        iterator_to_array($this->provider()->fetchNew(), false);

        $queries = $this->sparqlQueries();

        $countries = $queries->first(fn (string $q) => str_contains($q, 'wd:Q3624078'));
        $capitals = $queries->first(fn (string $q) => str_contains($q, 'wd:Q162620'));
        $cities = $queries->first(fn (string $q) => str_contains($q, 'wd:Q515'));

        $this->assertNotNull($countries);
        $this->assertStringContainsString('wdt:P576', $countries);
        $this->assertStringContainsString('wd:Q3024240', $countries);
        $this->assertStringNotContainsString('wdt:P17 wd:', $countries);
        $this->assertStringContainsString('AS ?hasImage', $countries);
        $this->assertStringContainsString('AS ?hasEswiki', $countries);
        $this->assertNotNull($capitals);
        $this->assertStringContainsString('wdt:P36', $capitals);
        $this->assertStringContainsString('wdt:P17 wd:Q29', $capitals); // la clase incluye provincias históricas (La Habana, Santa Fe…)
        $this->assertNotNull($cities);
        $this->assertStringContainsString('> 300000', $cities);
        // Decimal: con un literal entero, rangeSafe no usa el índice (P1082 es xsd:decimal).
        $this->assertStringContainsString('> 300000.0)', $cities);
        $this->assertStringContainsString('wd:Q515', $cities);
        $this->assertStringContainsString('wd:Q15284', $cities);
        // La población (con rangeSafe) va antes que el país: si no, WDQS agota los 60 s en EE. UU. o Alemania.
        $this->assertStringContainsString('hint:rangeSafe true', $cities);
        $this->assertLessThan(strpos($cities, 'wdt:P17 wd:'), strpos($cities, 'wdt:P1082'));

        foreach ($queries as $query) {
            $this->assertStringContainsString('schema:isPartOf <https://es.wikipedia.org/>', $query);
            $this->assertStringContainsString('wdt:P18', $query);
        }
    }

    public function test_la_consulta_de_ciudades_excluye_condados_provincias_y_areas_metropolitanas(): void
    {
        Http::fake([self::SPARQL => $this->sparql()]);

        iterator_to_array($this->provider()->fetchNew(), false);

        $cities = $this->sparqlQueries()->first(fn (string $q) => str_contains($q, 'wd:Q15284'));

        $this->assertNotNull($cities);

        foreach (['wd:Q28575', 'wd:Q34876', 'wd:Q1907114', 'wd:Q1952852'] as $excluded) {
            $this->assertStringContainsString($excluded, $cities);
        }

        // Las instancias directas de una clase de ciudad no se excluyen nunca (Berlín, Tokio…).
        $this->assertStringContainsString('?keptClass', $cities);
        $this->assertStringContainsString('?excludedClass', $cities);
        $this->assertStringContainsString('wd:Q15284', $cities);
        // La exclusión va después del país: se evalúa sobre pocos candidatos.
        $this->assertGreaterThan(strpos($cities, 'wdt:P17 wd:'), strpos($cities, '?excludedClass'));
    }

    public function test_el_alcance_salva_ciudades_que_tambien_son_division_y_la_lista_fija(): void
    {
        Http::fake([self::SPARQL => $this->sparql()]);

        iterator_to_array($this->provider()->fetchNew(), false);

        $cities = $this->sparqlQueries()->first(fn (string $q) => str_contains($q, 'wd:Q15284'));

        $this->assertNotNull($cities);
        $this->assertStringContainsString('?item IN (wd:Q1345, wd:Q2141)', $cities);
        $this->assertStringContainsString('MINUS { ?adminClass wdt:P279* wd:Q515 }', $cities);
        $this->assertStringContainsString('?cityClass wdt:P279* wd:Q515', $cities);
        // WDQS evalúa mal un FILTER NOT EXISTS anidado dentro de EXISTS.
        $this->assertStringNotContainsString('FILTER NOT EXISTS { ?adminClass', $cities);
        $this->assertGreaterThan(strpos($cities, 'wdt:P17 wd:'), strpos($cities, '?adminClass'));
    }

    public function test_deduplica_la_ciudad_y_su_municipio_y_conserva_homonimos_lejanos(): void
    {
        Log::spy();
        $sparql = $this->sparql();
        Http::fake([self::SPARQL => function (Request $request) use ($sparql) {
            if (str_contains($request['query'] ?? '', 'wd:Q3624078')) {
                return Http::response($this->sparqlCountries([['Q35', 'Dinamarca'], ['Q148', 'China']]));
            }

            return $sparql($request);
        }]);

        $ids = iterator_to_array($this->provider()->fetchNew(), false);

        $this->assertSame(1, count(array_filter($ids, fn ($id) => in_array($id, ['Q1748', 'Q504125'], true))));
        $this->assertContains('Q1748', $ids); // la ciudad gana aunque el municipio tenga más población
        $this->assertNotContains('Q504125', $ids);
        $this->assertContains('Q25319', $ids);
        $this->assertContains('Q68481', $ids); // los dos Fuzhou están a cientos de km
        $this->assertContains('Q1018390', $ids);
        $this->assertLogged('destinos duplicados', ['qids' => ['Q504125']], level: 'info');
    }

    /**
     * Respuesta de la consulta de países con los QID y nombres dados.
     *
     * @param  list<array{string, string}>  $countries
     * @return array<string, mixed>
     */
    private function sparqlCountries(array $countries): array
    {
        $uri = fn (string $qid) => ['type' => 'uri', 'value' => "http://www.wikidata.org/entity/{$qid}"];

        return ['head' => ['vars' => ['item', 'itemLabel']], 'results' => ['bindings' => array_map(fn (array $country) => [
            'item' => $uri($country[0]),
            'itemLabel' => ['type' => 'literal', 'value' => $country[1]],
            'hasImage' => ['type' => 'literal', 'value' => 'true'],
            'hasEswiki' => ['type' => 'literal', 'value' => 'true'],
        ], $countries)]];
    }

    public function test_duplicates_prefiere_la_ciudad_y_despues_la_mayor_poblacion(): void
    {
        $candidate = fn (string $qid, bool $isCity, ?int $population, ?float $lat = 55.676, ?float $lng = 12.568, ?string $country = 'Dinamarca') => [
            'qid' => $qid, 'name' => 'Copenhague', 'country' => $country, 'lat' => $lat, 'lng' => $lng, 'is_city' => $isCity, 'population' => $population,
        ];

        // Con una ciudad entre ellos, gana la ciudad aunque tenga menos población.
        $this->assertSame(['Q2'], WikidataPlaceProvider::duplicates([$candidate('Q2', false, 900000), $candidate('Q1', true, 600000)]));
        // Sin ciudades, gana el más poblado.
        $this->assertSame(['Q1'], WikidataPlaceProvider::duplicates([$candidate('Q1', false, 100), $candidate('Q2', false, 500)]));
        // Con la misma población, el QID más bajo.
        $this->assertSame(['Q9'], WikidataPlaceProvider::duplicates([$candidate('Q9', false, 500), $candidate('Q2', false, 500)]));
        // Sin coordenadas en alguno, o con otro país, no se descarta ninguno.
        $this->assertSame([], WikidataPlaceProvider::duplicates([$candidate('Q1', false, 500), $candidate('Q2', false, 100, null, null)]));
        $this->assertSame([], WikidataPlaceProvider::duplicates([$candidate('Q1', false, 500), $candidate('Q2', false, 100, country: 'Suecia')]));
        // Lejos (más de 25 km) son homónimos distintos.
        $this->assertSame([], WikidataPlaceProvider::duplicates([$candidate('Q1', false, 500), $candidate('Q2', false, 100, 56.5, 12.6)]));
    }

    public function test_fetch_rellena_la_region(): void
    {
        $this->fakeMadrid();

        $data = $this->provider()->fetch('Q2807');

        $this->assertSame('Comunidad de Madrid', $data->attributes['region']);
        $query = $this->sparqlQueries()[0];
        $this->assertStringContainsString('wdt:P131+', $query);
        $this->assertStringContainsString('wdt:P131 wd:Q29', $query);
    }

    public function test_un_pais_no_pide_region(): void
    {
        $this->fakeMadrid();

        $data = $this->provider()->fetch('Q29');

        $this->assertArrayNotHasKey('region', $data->attributes);
        $this->assertCount(0, $this->sparqlQueries()->filter(fn (string $query) => str_contains($query, 'wdt:P131')));
    }

    /**
     * Fila de WDQS de un lugar de interés, en el centro de Madrid si no se dice otra cosa.
     *
     * @param  array<string, string>  $values  variables que cambian o se añaden
     * @return array<string, array{value: string}>
     */
    private function landmarkRow(string $name, string $file, array $values = []): array
    {
        return array_map(fn (string $value) => ['value' => $value], [
            'placeLabel' => $name,
            'image' => 'http://commons.wikimedia.org/wiki/Special:FilePath/'.rawurlencode($file),
            'coords' => 'Point(-3.69 40.41)',
            'isWorldHeritage' => 'false',
            ...$values,
        ]);
    }

    /**
     * Madrid y España con esos lugares de interés. Commons responde en otro orden, y sin licencia para $unlicensed.
     *
     * @param  list<array<string, array{value: string}>>|null  $rows  null: la consulta falla
     */
    private function fakeLandmarks(?array $rows, ?string $unlicensed = null): void
    {
        Http::fake([
            self::WIKIDATA => $this->wikidataEntities(['Q2807' => 'Q2807-madrid', 'Q29' => 'Q29-espana']),
            self::SPARQL => fn (Request $request) => match (true) {
                ! str_contains($request['query'], 'wdt:P1435') => Http::response($this->fixture('catalog/wikidata/sparql-region-Q2807.json')),
                $rows === null => Http::response([], 500),
                default => Http::response(['results' => ['bindings' => $rows]]),
            },
            self::COMMONS => fn (Request $request) => Http::response(isset($request['iiurlwidth'])
                ? ['query' => ['pages' => array_map(fn (string $title) => ['title' => $title, 'imageinfo' => [[
                    'thumburl' => 'https://thumb.wikimedia.org/'.rawurlencode($title),
                    'descriptionurl' => 'https://commons.wikimedia.org/wiki/'.rawurlencode($title),
                    'extmetadata' => [
                        'Artist' => ['value' => 'Ejemplo'],
                        ...($title === "File:{$unlicensed}" ? [] : ['LicenseShortName' => ['value' => 'CC BY 4.0']]),
                    ],
                ]]], array_reverse(explode('|', $request['titles'])))]]
                : $this->fixture('catalog/commons/imageinfo-con-licencia.json')),
        ]);
    }

    /** @return list<string>|null */
    private function landmarkNames(string $qid = 'Q2807'): ?array
    {
        $landmarks = $this->provider()->fetch($qid)->landmarks;

        return $landmarks !== null ? array_column($landmarks, 'name') : null;
    }

    public function test_una_ciudad_guarda_sus_lugares_de_interes_en_orden_y_con_el_credito_de_la_foto(): void
    {
        $this->fakeLandmarks([
            $this->landmarkRow('Museo del Prado', 'Prado (Madrid).jpg', ['isWorldHeritage' => 'true', 'article' => 'https://es.wikipedia.org/wiki/Museo_del_Prado']),
            $this->landmarkRow('Puerta de Alcalá', 'Alcala.jpg'),
        ]);

        $landmarks = $this->provider()->fetch('Q2807')->landmarks;

        $this->assertSame([
            'name' => 'Museo del Prado',
            'is_world_heritage' => true,
            'wikipedia_url' => 'https://es.wikipedia.org/wiki/Museo_del_Prado',
            'image_url' => 'https://thumb.wikimedia.org/File%3APrado%20%28Madrid%29.jpg',
            'license' => 'CC BY 4.0',
            'author' => 'Ejemplo',
            'source_url' => 'https://commons.wikimedia.org/wiki/File%3APrado%20%28Madrid%29.jpg',
        ], $landmarks[0]);
        $this->assertSame('Puerta de Alcalá', $landmarks[1]['name']);
        $this->assertFalse($landmarks[1]['is_world_heritage']);
        $this->assertNull($landmarks[1]['wikipedia_url']);
        $this->assertStringContainsString('wd:Q2807', $this->sparqlQueries()->last());
        $this->assertStringContainsString('FILTER(?links > 1)', $this->sparqlQueries()->last());
        // La foto del destino y, en una sola petición, las de los lugares.
        $this->assertSame(2, $this->countRequests('commons.wikimedia.org'));
    }

    public function test_un_pais_guarda_sus_lugares_patrimonio_de_la_humanidad_esten_donde_esten(): void
    {
        $this->fakeLandmarks([$this->landmarkRow('Parque nacional del Teide', 'Teide.jpg', ['isWorldHeritage' => 'true', 'coords' => 'Point(-16.6 28.2)'])]);

        $this->assertSame(['Parque nacional del Teide'], $this->landmarkNames('Q29'));
        $this->assertStringContainsString('VALUES ?country { wd:Q29 } ?place wdt:P17 ?country ; wdt:P1435 wd:Q9259', $this->sparqlQueries()->last());
    }

    public function test_guarda_como_mucho_12_lugares_de_interes(): void
    {
        $this->fakeLandmarks(array_map(fn (int $number) => $this->landmarkRow("Lugar {$number}", "{$number}.jpg"), range(1, 15)));

        $this->assertSame(array_map(fn (int $number) => "Lugar {$number}", range(1, 12)), $this->landmarkNames());
    }

    public function test_sin_lugares_de_interes_la_lista_queda_vacia_y_no_pide_fotos(): void
    {
        $this->fakeLandmarks([]);

        $this->assertSame([], $this->landmarkNames());
        $this->assertSame(1, $this->countRequests('commons.wikimedia.org')); // la foto del destino
    }

    public function test_si_falla_la_consulta_de_lugares_de_interes_el_destino_se_guarda_sin_saberlos(): void
    {
        Log::spy();
        $this->fakeLandmarks(null);

        $data = $this->provider()->fetch('Q2807');

        $this->assertNull($data->landmarks);
        $this->assertSame('Comunidad de Madrid', $data->attributes['region']);
        $this->assertCount(1, $data->images);
        $this->assertLogged('fallaron los lugares de interés', ['qid' => 'Q2807']);
    }

    public function test_descarta_el_lugar_de_interes_cuya_foto_no_tiene_licencia(): void
    {
        $this->fakeLandmarks([$this->landmarkRow('Sin licencia', 'Sin licencia.jpg'), $this->landmarkRow('Museo del Prado', 'Prado.jpg')], unlicensed: 'Sin licencia.jpg');

        $this->assertSame(['Museo del Prado'], $this->landmarkNames());
    }

    public function test_descarta_los_lugares_de_interes_lejanos_o_sin_coordenadas_de_una_ciudad(): void
    {
        $this->fakeLandmarks([
            $this->landmarkRow('Teide', 'Teide.jpg', ['coords' => 'Point(-16.6 28.2)']),
            $this->landmarkRow('Sin coordenadas', 'Cuadro.jpg', ['coords' => '']),
            $this->landmarkRow('Monasterio de El Escorial', 'Escorial.jpg', ['coords' => 'Point(-4.148 40.589)']),
        ]);

        $this->assertSame(['Monasterio de El Escorial'], $this->landmarkNames());
    }

    public function test_descarta_los_lugares_de_interes_sin_nombre_o_con_una_foto_repetida(): void
    {
        $this->fakeLandmarks([
            $this->landmarkRow('Q12345', 'Otra.jpg'),
            $this->landmarkRow('Chichén Itzá', 'Castillo.jpg'),
            $this->landmarkRow('Templo de Kukulcán', 'Castillo.jpg'),
        ]);

        $this->assertSame(['Chichén Itzá'], $this->landmarkNames());
    }

    public function test_foto_sin_autor_en_dominio_publico_se_guarda_sin_autor(): void
    {
        $this->fakeMadrid('imageinfo-sin-autor-dominio-publico');

        $images = $this->provider()->fetch('Q2807')->images;

        $this->assertCount(1, $images);
        $this->assertNull($images[0]['author']);
        $this->assertSame('Public domain', $images[0]['license']);
    }

    public function test_foto_sin_autor_con_atribucion_obligatoria_usa_el_usuario(): void
    {
        $this->fakeMadrid('imageinfo-sin-autor-con-usuario');

        $images = $this->provider()->fetch('Q2807')->images;

        $this->assertCount(1, $images);
        $this->assertSame('Paul Richter', $images[0]['author']);
        $this->assertSame('CC BY-SA 3.0', $images[0]['license']);
    }

    public function test_un_pais_con_mapa_usa_la_foto_de_su_capital(): void
    {
        Log::spy();
        $this->fakeMadrid(spain: 'Q29-espana-mapa');

        $data = $this->provider()->fetch('Q29');

        $this->assertCount(1, $data->images);
        $this->assertStringContainsString('Madrid_-_Palacio_Real.jpg', $data->images[0]['url']);
        $this->assertLogged('es un mapa', level: 'info');
    }

    public function test_un_pais_con_mapa_y_capital_sin_foto_entra_sin_foto(): void
    {
        $this->fakeMadrid(entity: 'Q2807-madrid-sin-foto', spain: 'Q29-espana-mapa');

        $data = $this->provider()->fetch('Q29');

        $this->assertSame([], $data->images);
        $this->assertSame(0, $this->countRequests('commons.wikimedia.org'));
    }

    public function test_classify_marca_el_alcance_y_si_es_ciudad(): void
    {
        Http::fake([self::SPARQL => Http::response(['head' => ['vars' => []], 'results' => ['bindings' => [
            ['item' => ['value' => 'http://www.wikidata.org/entity/Q2807'], 'inScope' => ['value' => 'true'], 'isCity' => ['value' => 'true']],
            ['item' => ['value' => 'http://www.wikidata.org/entity/Q504125'], 'inScope' => ['value' => 'true'], 'isCity' => ['value' => 'false']],
            ['item' => ['value' => 'http://www.wikidata.org/entity/Q1234'], 'inScope' => ['value' => 'false'], 'isCity' => ['value' => 'false']],
        ]]])]);

        $result = $this->provider()->classify(['Q2807', 'Q504125', 'Q1234', 'no-es-un-qid']);

        $this->assertSame([
            'Q2807' => ['in_scope' => true, 'is_city' => true],
            'Q504125' => ['in_scope' => true, 'is_city' => false],
            'Q1234' => ['in_scope' => false, 'is_city' => false],
        ], $result);
        $this->assertSame(1, $this->countRequests('query.wikidata.org'));
        $query = $this->sparqlQueries()[0];
        $this->assertStringContainsString('VALUES ?item', $query);
        $this->assertStringContainsString('wd:Q1234', $query);
        $this->assertStringNotContainsString('no-es-un-qid', $query);
        $this->assertStringContainsString('?excludedClass', $query);
        $this->assertStringContainsString('?item IN (wd:Q1345, wd:Q2141)', $query);
        $this->assertStringContainsString('MINUS { ?adminClass', $query);
    }

    public function test_el_esquema_de_atributos(): void
    {
        $schema = collect(WikidataPlaceProvider::ATTRIBUTE_SCHEMA)->keyBy('key');

        $this->assertSame([
            'kind', 'region', 'country', 'population', 'coordinates',
            'area', 'elevation', 'languages', 'currencies', 'time_zones', 'demonym', 'founded',
        ], $schema->keys()->all());
        $this->assertSame(['kind', 'region', 'country'], $schema->where('filterable', true)->keys()->all());
        $this->assertTrue($schema['region']['show_in_card']);
        $this->assertFalse($schema['coordinates']['show_in_card']);
        $this->assertSame('coordinates', $schema['coordinates']['type']);
    }

    /**
     * Declaración de Wikidata con el valor y los calificadores dados (propiedad => valor).
     *
     * @param  array<string, mixed>  $value
     * @param  array<string, array<string, mixed>>  $qualifiers
     * @return array<string, mixed>
     */
    private function statement(array $value, array $qualifiers = [], string $rank = 'normal'): array
    {
        return [
            'mainsnak' => ['snaktype' => 'value', 'datavalue' => ['value' => $value]],
            'qualifiers' => array_map(fn (array $qualifier) => [['snaktype' => 'value', 'datavalue' => ['value' => $qualifier]]], $qualifiers),
            'rank' => $rank,
        ];
    }

    /** @return array{amount: string, unit: string} */
    private function amount(string $amount, string $unit): array
    {
        return ['amount' => $amount, 'unit' => "http://www.wikidata.org/entity/{$unit}"];
    }

    /**
     * Atributos de un lugar con esas declaraciones. La etiqueta de cada entidad es «Etiqueta de» y su QID.
     *
     * @param  array<string, list<array<string, mixed>>>  $claims
     * @return array<string, mixed>
     */
    private function attributesWith(array $claims, string $kindId = WikidataPlaceProvider::COUNTRY_CLASSES[0]): array
    {
        Http::fake([self::SPARQL => $this->sparql(), self::WIKIDATA => fn (Request $request) => Http::response(['entities' => collect(explode('|', $request['ids']))
            ->mapWithKeys(fn (string $qid) => [$qid => $request['props'] === 'labels'
                ? ['id' => $qid, 'labels' => ['es' => ['language' => 'es', 'value' => "Etiqueta de {$qid}"]]]
                : ['id' => $qid, 'labels' => ['es' => ['language' => 'es', 'value' => 'Lugar']], 'claims' => ['P31' => [$this->statement(['id' => $kindId])], ...$claims]],
            ])->all()])]);

        return $this->provider()->fetch('Q1')->attributes;
    }

    public function test_un_pais_guarda_sus_idiomas_monedas_y_husos_vigentes_con_una_sola_peticion_de_etiquetas(): void
    {
        $end = ['P582' => ['time' => '+2002-02-28T00:00:00Z']];
        $part = ['P518' => ['id' => 'Q5705']];

        $attributes = $this->attributesWith([
            // Un idioma de una parte del país no cuenta.
            'P37' => [$this->statement(['id' => 'Q11']), $this->statement(['id' => 'Q12']), $this->statement(['id' => 'Q13'], $part)],
            // Una moneda antigua no cuenta ni oculta a la vigente, aunque sea preferred.
            'P38' => [$this->statement(['id' => 'Q21'], $end, 'preferred'), $this->statement(['id' => 'Q22'])],
            // Un país con varios husos los guarda todos, menos el horario de verano.
            'P421' => [
                $this->statement(['id' => 'Q31'], ['P1264' => ['id' => 'Q1777301']]),
                $this->statement(['id' => 'Q32'], ['P1264' => ['id' => 'Q36669']]),
                $this->statement(['id' => 'Q33'], $part),
            ],
        ]);

        $this->assertSame(['Etiqueta de Q11', 'Etiqueta de Q12'], $attributes['languages']);
        $this->assertSame(['Etiqueta de Q22'], $attributes['currencies']);
        $this->assertSame(['Etiqueta de Q31', 'Etiqueta de Q33'], $attributes['time_zones']);
        $this->assertSame(
            ['Q11|Q12|Q22|Q31|Q33'],
            Http::recorded(fn (Request $request) => ($request['props'] ?? null) === 'labels')->map(fn (array $pair) => $pair[0]['ids'])->values()->all(),
        );
    }

    public function test_una_ciudad_no_guarda_idioma_ni_moneda(): void
    {
        $attributes = $this->attributesWith([
            'P37' => [$this->statement(['id' => 'Q11'])],
            'P38' => [$this->statement(['id' => 'Q22'])],
            'P421' => [$this->statement(['id' => 'Q31'])],
        ], kindId: 'Q515');

        $this->assertSame(['kind' => 'ciudad', 'time_zones' => ['Etiqueta de Q31']], $attributes);
    }

    #[TestWith(['P2046', '+604.4551', 'Q712226', ['area' => 604.46]])]
    #[TestWith(['P2046', '+911060000', 'Q25343', ['area' => 911.06]])]
    #[TestWith(['P2046', '+202', 'Q35852', ['area' => 2.02]])]
    #[TestWith(['P2046', '+100', 'Q232291', ['area' => 259.0]])]
    #[TestWith(['P2046', '+1000', 'Q81292', ['area' => 4.05]])]
    #[TestWith(['P2046', '+604', 'Q11573', []])]
    #[TestWith(['P2044', '-28', 'Q11573', ['elevation' => -28]])]
    #[TestWith(['P2044', '+0', 'Q11573', ['elevation' => 0]])]
    #[TestWith(['P2044', '+2.24', 'Q828224', ['elevation' => 2240]])]
    #[TestWith(['P2044', '+587', 'Q3710', ['elevation' => 179]])]
    #[TestWith(['P2044', '+587', 'Q174728', []])]
    public function test_convierte_la_superficie_y_la_altitud_y_descarta_las_unidades_desconocidas(string $property, string $amount, string $unit, array $expected): void
    {
        $attributes = $this->attributesWith([$property => [$this->statement($this->amount($amount, $unit))]]);

        $this->assertSame(['kind' => 'país', ...$expected], $attributes);
    }

    public function test_la_superficie_respeta_el_rango_y_es_la_de_todo_el_lugar(): void
    {
        $attributes = $this->attributesWith(['P2046' => [
            $this->statement($this->amount('+349390', 'Q712226'), ['P518' => ['id' => 'Q11081619']], 'preferred'),
            $this->statement($this->amount('+357170', 'Q712226')),
            $this->statement($this->amount('+357588', 'Q712226'), rank: 'preferred'),
        ]]);

        $this->assertSame(357588.0, $attributes['area']);
    }

    public function test_el_gentilicio_es_el_primero_en_espanol(): void
    {
        $attributes = $this->attributesWith(['P1549' => [
            $this->statement(['text' => 'Limean', 'language' => 'en'], rank: 'preferred'),
            $this->statement(['text' => 'Limeño', 'language' => 'es']),
            $this->statement(['text' => 'limeña', 'language' => 'es']),
        ]]);

        $this->assertSame('limeño', $attributes['demonym']);
    }

    #[TestWith(['+1492-10-12T00:00:00Z', 11, '1492'])]
    #[TestWith(['+0047-00-00T00:00:00Z', 9, '47'])]
    #[TestWith(['-0753-04-21T00:00:00Z', 11, '753 a. C.'])]
    #[TestWith(['+1830-00-00T00:00:00Z', 8, 'década de 1830'])]
    #[TestWith(['+0300-00-00T00:00:00Z', 7, 'siglo III'])]
    #[TestWith(['+0201-00-00T00:00:00Z', 7, 'siglo III'])]
    #[TestWith(['-0001-00-00T00:00:00Z', 7, 'siglo I a. C.'])]
    #[TestWith(['-3000-00-00T00:00:00Z', 6, 'III milenio a. C.'])]
    #[TestWith(['-10000-00-00T00:00:00Z', 5, null])]
    public function test_la_fundacion_respeta_la_precision_de_wikidata(string $time, int $precision, ?string $expected): void
    {
        $attributes = $this->attributesWith(['P571' => [$this->statement(['time' => $time, 'precision' => $precision])]]);

        $this->assertSame($expected, $attributes['founded'] ?? null);
    }
}

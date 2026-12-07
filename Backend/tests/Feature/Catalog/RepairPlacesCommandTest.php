<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class RepairPlacesCommandTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private const SPARQL = 'query.wikidata.org/sparql*';

    private Category $category;

    /** @var array<string, Item> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['catalog.user_agent' => 'KudosTest/1.0 (+https://kudos.test)']);
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Cache::flush();
        Queue::fake();

        $this->category = $this->createCategory('destinos', 'Destinos');

        $this->items = [
            // La ciudad y su municipio: mismo nombre y a pocos km (se queda la ciudad).
            'Q1748' => $this->city('Q1748', 'Copenhague', 55.676, 12.568, 660000),
            'Q504125' => $this->city('Q504125', 'Copenhague', 55.67, 12.55, 1400000),
            // Un condado: fuera del alcance.
            'Q1234' => $this->city('Q1234', 'Condado de Ejemplo', 40.0, -3.0, 500000),
            // Una ciudad completa, otra sin foto y otra sin región (esta, ausente de la respuesta de Wikidata: se conserva).
            'Q25319' => $this->city('Q25319', 'Aarhus', 56.1572, 10.2039, 360000),
            'Q5' => $this->city('Q5', 'Odense', 55.4, 10.38, 180000, photo: false),
            'Q6' => $this->city('Q6', 'Vejle', 55.7, 9.53, 60000, region: false),
        ];
    }

    private function city(string $qid, string $name, float $lat, float $lng, int $population, bool $region = true, bool $photo = true): Item
    {
        return $this->createItem(
            $this->category,
            array_merge(
                ['name' => $name, 'wikidata_id' => $qid, 'attributes' => array_filter([
                    'kind' => 'ciudad',
                    'region' => $region ? 'Región' : null,
                    'country' => 'Dinamarca',
                    'population' => $population,
                    'coordinates' => ['lat' => $lat, 'lng' => $lng],
                ], fn ($value) => $value !== null)],
                $photo ? [] : ['images' => []],
            ),
        );
    }

    /** Falsea WDQS: Q1234 queda fuera del alcance y solo Q1748 y Q25319 son instancias directas de «ciudad». */
    private function fakeSparql(): void
    {
        $binding = fn (string $qid, bool $inScope, bool $isCity) => [
            'item' => ['value' => "http://www.wikidata.org/entity/{$qid}"],
            'inScope' => ['value' => $inScope ? 'true' : 'false'],
            'isCity' => ['value' => $isCity ? 'true' : 'false'],
        ];

        Http::fake([self::SPARQL => Http::response(['head' => ['vars' => []], 'results' => ['bindings' => [
            $binding('Q1748', true, true),
            $binding('Q504125', true, false),
            $binding('Q1234', false, false),
            $binding('Q25319', true, true),
            $binding('Q5', true, true),
        ]]])]);
    }

    private function itemStatus(string $qid): string
    {
        return $this->items[$qid]->fresh()->status;
    }

    /** @return list<string> */
    private function enqueued(): array
    {
        return Queue::pushed(ImportCatalogItemJob::class)->map(fn (ImportCatalogItemJob $job) => $job->externalId)->sort()->values()->all();
    }

    public function test_dry_run_lista_sin_cambiar_nada(): void
    {
        $this->fakeSparql();

        $this->artisan('catalog:repair-places', ['--dry-run' => true])
            ->expectsOutputToContain('Simulación: se retirarían 2 destinos (1 fuera del alcance y 1 duplicados) y se encolarían 2 importaciones (1 sin foto y 1 sin región).')
            ->assertSuccessful();

        foreach (array_keys($this->items) as $qid) {
            $this->assertSame(Item::STATUS_ACTIVE, $this->itemStatus($qid));
        }
        Queue::assertNothingPushed();
    }

    public function test_retira_fuera_de_alcance_y_duplicados_y_encola_lo_que_falta(): void
    {
        $this->fakeSparql();

        $this->artisan('catalog:repair-places')
            ->expectsOutputToContain('Se han retirado 2 destinos (1 fuera del alcance y 1 duplicados) y se han encolado 2 importaciones')
            ->assertSuccessful();

        $this->assertSame(Item::STATUS_INACTIVE, $this->itemStatus('Q1234'));
        $this->assertSame(Item::STATUS_INACTIVE, $this->itemStatus('Q504125'));
        $this->assertSame(Item::STATUS_ACTIVE, $this->itemStatus('Q1748'));
        $this->assertSame(Item::STATUS_ACTIVE, $this->itemStatus('Q25319'));
        // Se reimportan la ciudad sin foto y la que no tiene región; la completa y los retirados, no.
        $this->assertSame(['Q5', 'Q6'], $this->enqueued());
    }

    public function test_si_wikidata_falla_no_cambia_nada(): void
    {
        config(['catalog.http.retry_times' => 1]);
        Http::fake([self::SPARQL => Http::response([], 500)]);

        $this->artisan('catalog:repair-places')
            ->expectsOutputToContain('No se pudo consultar Wikidata; no se ha cambiado nada.')
            ->assertExitCode(1);

        foreach (array_keys($this->items) as $qid) {
            $this->assertSame(Item::STATUS_ACTIVE, $this->itemStatus($qid));
        }
        Queue::assertNothingPushed();
        $this->assertSame(1, Http::recorded(fn (Request $request) => str_contains($request->url(), 'query.wikidata.org'))->count());
    }

    public function test_conserva_las_ciudades_que_salva_el_alcance_y_retira_condados_y_distritos(): void
    {
        $this->items += [
            'Q1345' => $this->city('Q1345', 'Filadelfia', 39.95, -75.17, 1580000),
            'Q35997' => $this->city('Q35997', 'Esmirna', 38.42, 27.14, 2900000),
            'Q2141' => $this->city('Q2141', 'Halifax', 44.65, -63.57, 440000),
            'Q11299' => $this->city('Q11299', 'Manhattan', 40.78, -73.97, 1630000),
            'Q370654' => $this->city('Q370654', 'Condado de Waukesha', 43.01, -88.23, 400000),
        ];

        // Falsea WDQS según la consulta: solo salva a Filadelfia y Halifax con la lista fija y a Esmirna con la
        // regla de las clases directas; Manhattan, Waukesha y el condado de ejemplo quedan siempre fuera.
        Http::fake([self::SPARQL => function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
            $query = (string) $params['query'];
            $withList = str_contains($query, '?item IN (wd:Q1345, wd:Q2141)');
            $withDirectClasses = str_contains($query, 'MINUS { ?adminClass');

            $binding = fn (string $qid, bool $inScope, bool $isCity) => [
                'item' => ['value' => "http://www.wikidata.org/entity/{$qid}"],
                'inScope' => ['value' => $inScope ? 'true' : 'false'],
                'isCity' => ['value' => $isCity ? 'true' : 'false'],
            ];

            return Http::response(['head' => ['vars' => []], 'results' => ['bindings' => [
                $binding('Q1748', true, true),
                $binding('Q504125', true, false),
                $binding('Q1234', false, false),
                $binding('Q25319', true, true),
                $binding('Q5', true, true),
                $binding('Q1345', $withList, false),
                $binding('Q2141', $withList, false),
                $binding('Q35997', $withDirectClasses, false),
                $binding('Q11299', false, false),
                $binding('Q370654', false, false),
            ]]]);
        }]);

        $this->artisan('catalog:repair-places')->assertSuccessful();

        foreach (['Q1345', 'Q35997', 'Q2141'] as $qid) {
            $this->assertSame(Item::STATUS_ACTIVE, $this->itemStatus($qid), $qid);
        }
        foreach (['Q11299', 'Q370654', 'Q1234'] as $qid) {
            $this->assertSame(Item::STATUS_INACTIVE, $this->itemStatus($qid), $qid);
        }
    }
}

<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\SyncClimateJob;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;
use UnexpectedValueException;

class SyncClimateCommandTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, RefreshDatabase;

    private Category $places;

    protected function setUp(): void
    {
        parent::setUp();

        $this->places = $this->createCategory('destinos', 'Destinos');
    }

    private function city(array $attrs = []): Item
    {
        return $this->createItem($this->places, [
            'attributes' => ['kind' => 'ciudad', 'coordinates' => ['lat' => 41.3825, 'lng' => 2.176944]], ...$attrs,
        ]);
    }

    /** España, con las coordenadas de su centro. */
    private function country(): Item
    {
        return $this->createItem($this->places, [
            'wikidata_id' => 'Q29', 'attributes' => ['kind' => 'país', 'coordinates' => ['lat' => 40.2, 'lng' => -3.5]],
        ]);
    }

    private function fakePower(array $changes = [], int $status = 200, string $spain = 'Q29-espana-mapa'): void
    {
        $body = $this->fixture('catalog/nasa-power/climatology-madrid.json');

        foreach ($changes as $path => $value) {
            data_set($body, $path, $value);
        }

        Http::fake([
            'power.larc.nasa.gov/*' => Http::response($body, $status),
            'www.wikidata.org/*' => $this->wikidataEntities(['Q29' => $spain, 'Q2807' => 'Q2807-madrid']),
        ]);
    }

    public function test_encola_los_destinos_activos_con_coordenadas_sin_consultar(): void
    {
        $pending = $this->city();
        $this->city(['climate_synced_at' => now()->subYear()]);
        $this->city(['status' => Item::STATUS_INACTIVE]);
        $this->city(['attributes' => ['kind' => 'ciudad']]);
        $this->createItem($this->createCategory());
        Queue::fake();

        $this->artisan('catalog:sync-climate')->assertSuccessful();

        Queue::assertPushedOn('catalog', SyncClimateJob::class);
        $this->assertSame([$pending->id], Queue::pushed(SyncClimateJob::class)->pluck('itemId')->all());
    }

    public function test_guarda_las_medias_con_la_precipitacion_al_mes_sin_tocar_el_resto_de_la_ficha(): void
    {
        $this->fakePower();
        $item = $this->city();
        $this->travel(1)->hours();

        SyncClimateJob::dispatchSync($item->id);

        $fresh = $item->fresh();
        $this->assertEquals([
            'temperatures' => [3.8, 4.7, 7.9, 11.2, 15.7, 21.8, 25.3, 24.8, 20.0, 14.1, 7.6, 4.4],
            // Enero: 1,21 mm al día × 31; febrero: 1,37 × 28,25.
            'precipitation' => [37.5, 38.7, 48.1, 52.2, 42.5, 21.6, 8.7, 13.6, 24.3, 65.7, 53.7, 40.3],
            'period' => '2001-2025',
            'version' => 'v2.10.2',
            'accessed_on' => now()->toDateString(),
        ], $fresh->climate);
        $this->assertEquals(now()->startOfSecond(), $fresh->climate_synced_at);
        $this->assertEquals($item->updated_at->startOfSecond(), $fresh->updated_at);
        Http::assertSent(fn (Request $request) => $request['latitude'] == 41.3825
            && $request['longitude'] == 2.176944
            && $request['community'] === 'AG');
    }

    public function test_la_peticion_no_lleva_el_correo_de_contacto_del_user_agent(): void
    {
        config(['catalog.user_agent' => 'KudosBot/1.0 (+https://kudos.test; contacto@example.com)']);
        $this->fakePower();

        SyncClimateJob::dispatchSync($this->city()->id);

        Http::assertSent(fn (Request $request) => $request->header('User-Agent') === ['KudosBot/1.0 (+https://kudos.dcerdan.es)']);
    }

    public function test_si_falta_un_mes_no_hay_clima_ni_se_vuelve_a_pedir(): void
    {
        $this->fakePower(['properties.parameter.PRECTOTCORR.AUG' => -999]);
        $item = $this->city();

        SyncClimateJob::dispatchSync($item->id);

        $this->assertNull($item->fresh()->climate);
        $this->assertNotNull($item->fresh()->climate_synced_at);
    }

    #[TestWith([['parameters.T2M.units' => 'K']])]
    #[TestWith([['properties.parameter.T2M' => ['01' => 3.8]]])]
    #[TestWith([['header.fill_value' => null]])]
    public function test_si_cambian_las_unidades_o_el_formato_falla_sin_reintentos_y_no_guarda_nada(array $changes): void
    {
        $this->fakePower($changes);
        $item = $this->city();
        $job = (new SyncClimateJob($item->id))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        $job->assertFailedWith(UnexpectedValueException::class);
        $this->assertNull($item->fresh()->climate_synced_at);
    }

    public function test_con_un_429_persistente_el_destino_sigue_pendiente(): void
    {
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $this->fakePower(status: 429);
        $item = $this->city();

        $this->assertThrows(fn () => SyncClimateJob::dispatchSync($item->id), RequestException::class);

        $this->assertNull($item->fresh()->climate_synced_at);
        $this->assertSame(3, $this->countRequests('power.larc.nasa.gov'));
    }

    /** NASA POWER responde mientras $up sea true; si no, da ese estado o, sin estado, no hay conexión. */
    private function fakeUnstablePower(bool &$up, ?int $status = 503): void
    {
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $body = $this->fixture('catalog/nasa-power/climatology-madrid.json');

        Http::fake(['power.larc.nasa.gov/*' => function (Request $request) use (&$up, $status, $body) {
            return match (true) {
                $up => Http::response($body),
                $status === null => Http::failedConnection()($request),
                default => Http::response([], $status),
            };
        }]);
    }

    private function syncFails(Item $item): void
    {
        $this->assertThrows(fn () => SyncClimateJob::dispatchSync($item->id), HttpClientException::class);
    }

    #[TestWith([503])]
    #[TestWith([null])]
    public function test_con_nasa_power_caida_los_demas_destinos_terminan_sin_llamarla_y_siguen_pendientes(?int $status): void
    {
        $up = false;
        $this->fakeUnstablePower($up, $status);
        Log::spy();

        foreach (range(1, 3) as $i) {
            $this->syncFails($this->city());
        }
        foreach (range(1, 2) as $i) {
            SyncClimateJob::dispatchSync($this->city()->id);
        }

        // 3 destinos × 3 intentos.
        $this->assertSame(9, $this->countRequests('power.larc.nasa.gov'));
        $this->assertSame(5, Item::query()->whereNull('climate_synced_at')->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_los_fallos_puntuales_no_detienen_el_resto_del_lote(): void
    {
        $up = false;
        $this->fakeUnstablePower($up);

        foreach (range(1, 2) as $i) {
            $up = false;
            $this->syncFails($this->city());
            $this->syncFails($this->city());

            $up = true;
            $item = $this->city();
            SyncClimateJob::dispatchSync($item->id);
            $this->assertNotNull($item->fresh()->climate);
        }
    }

    public function test_pasada_la_pausa_el_comando_recupera_los_destinos_pendientes(): void
    {
        $up = false;
        $this->fakeUnstablePower($up);

        foreach (range(1, 3) as $i) {
            $this->syncFails($this->city());
        }

        $up = true;
        $this->travel(config('catalog.providers.nasa_power.pause_seconds'))->seconds();
        $this->artisan('catalog:sync-climate')->assertSuccessful();

        $this->assertSame(3, Item::query()->whereNotNull('climate')->count());
    }

    public function test_un_pais_usa_las_coordenadas_de_su_capital(): void
    {
        $this->fakePower();
        $item = $this->country();

        SyncClimateJob::dispatchSync($item->id);

        $this->assertNotNull($item->fresh()->climate);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'power.larc.nasa.gov')
            && $request['latitude'] == 40.416944
            && $request['longitude'] == -3.703333);
    }

    public function test_un_pais_sin_capital_conocida_no_tiene_clima(): void
    {
        $this->fakePower(spain: 'Q29-espana');
        $item = $this->country();

        SyncClimateJob::dispatchSync($item->id);

        $this->assertNull($item->fresh()->climate);
        $this->assertNotNull($item->fresh()->climate_synced_at);
        $this->assertSame(0, $this->countRequests('power.larc.nasa.gov'));
    }
}

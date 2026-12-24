<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\DownloadItemImagesJob;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemSource;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

/**
 * POST /api/catalog/import (importación bajo demanda de un título de la fuente externa).
 */
class CatalogImportApiTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, RefreshDatabase;

    private Category $peliculas;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Bus::fake([DownloadItemImagesJob::class]);

        $this->peliculas = $this->createCategory('peliculas', 'Películas');
        $this->createCategory('series', 'Series');
    }

    private function importar(string $externalId = 'movie:603', string $category = 'peliculas'): TestResponse
    {
        return $this->postJson('/api/catalog/import', ['category' => $category, 'external_id' => $externalId]);
    }

    private function fakeMovie(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json'))]);
    }

    private function linkItem(array $attrs = []): Item
    {
        $item = $this->createItem($this->peliculas, $attrs);

        $item->sources()->create(['provider' => 'tmdb', 'external_id' => 'movie:603', 'url' => 'https://www.themoviedb.org/movie/603', 'is_primary' => true]);

        return $item;
    }

    public function test_sin_sesion_responde_401(): void
    {
        Http::fake();

        $this->importar()->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

        $this->assertSame(0, Item::query()->count());
        Http::assertNothingSent();
    }

    public function test_un_usuario_baneado_responde_403(): void
    {
        Http::fake();
        $this->actingAsUser(['is_banned' => true]);

        $this->importar()->assertForbidden();

        $this->assertSame(0, Item::query()->count());
        Http::assertNothingSent();
    }

    public function test_importa_un_titulo_nuevo_responde_201_y_encola_las_imagenes(): void
    {
        $this->fakeMovie();
        $this->actingAsUser();

        $response = $this->importar()
            ->assertStatus(201)
            ->assertJsonPath('message', 'Título añadido a Kudos.')
            ->assertJsonPath('data.name', 'Matrix')
            ->assertJsonPath('data.category.slug', 'peliculas');

        $item = Item::query()->sole();
        $this->assertSame($item->id, $response->json('data.id'));
        $this->assertNull($item->creator_id);
        $this->assertSame(Item::STATUS_ACTIVE, $item->status);

        Bus::assertDispatched(
            DownloadItemImagesJob::class,
            fn ($job) => $job->itemId === $item->id && count($job->images) === 2,
        );
    }

    public function test_si_ya_existe_responde_200_con_item_id_sin_duplicar_ni_llamar_al_proveedor(): void
    {
        Http::fake();
        $this->actingAsUser();
        $item = $this->linkItem();

        $this->importar()
            ->assertOk()
            ->assertJsonPath('message', 'Este título ya estaba en Kudos.')
            ->assertJsonPath('data.item_id', $item->id);

        $this->assertSame(1, Item::query()->count());
        Http::assertNothingSent();
        Bus::assertNotDispatched(DownloadItemImagesJob::class);
    }

    public function test_importar_dos_veces_el_mismo_titulo_no_duplica(): void
    {
        $this->fakeMovie();
        $this->actingAsUser();

        $primero = $this->importar()->assertStatus(201);
        $segundo = $this->importar()->assertOk();

        $this->assertSame($primero->json('data.id'), $segundo->json('data.item_id'));
        $this->assertSame(1, Item::query()->count());
        $this->assertSame(1, ItemSource::query()->where('provider', 'tmdb')->count());
        $this->assertSame(1, $this->countRequests('/movie/603'));
    }

    public function test_si_coincide_por_qid_con_un_item_existente_responde_200(): void
    {
        $this->fakeMovie();
        $this->actingAsUser();
        $item = $this->createItem($this->peliculas, ['wikidata_id' => 'Q83495']);

        $this->importar()
            ->assertOk()
            ->assertJsonPath('data.item_id', $item->id);

        $this->assertSame(1, Item::query()->count());
        Bus::assertDispatched(DownloadItemImagesJob::class);
    }

    public function test_un_titulo_existente_inactivo_o_borrado_responde_409(): void
    {
        Http::fake();
        $this->actingAsUser();
        $item = $this->linkItem(['status' => Item::STATUS_INACTIVE]);

        $this->importar()->assertStatus(409)->assertJsonPath('error.code', 'conflict');

        $this->assertSame(Item::STATUS_INACTIVE, $item->fresh()->status);

        $item->update(['status' => Item::STATUS_ACTIVE]);
        $item->delete();

        $this->importar()->assertStatus(409)->assertJsonPath('error.code', 'conflict');

        Http::assertNothingSent();
    }

    public function test_si_la_fuente_no_lo_tiene_responde_404(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/999*' => Http::response($this->fixture('catalog/tmdb/not-found.json'), 404)]);
        $this->actingAsUser();

        $this->importar('movie:999')->assertNotFound()->assertJsonPath('error.code', 'not_found');

        $this->assertSame(0, Item::query()->count());
    }

    public function test_si_la_fuente_falla_responde_503_y_no_crea_nada(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response([], 500)]);
        $this->actingAsUser();

        $this->importar()->assertStatus(503)->assertJsonPath('error.code', 'catalog_unavailable');

        $this->assertSame(0, Item::query()->count());
        $this->assertSame(1, $this->countRequests('/movie/603'));
    }

    public function test_con_el_limite_de_peticiones_agotado_responde_503_sin_esperar_mas_del_maximo(): void
    {
        // Reloj sincronizado con las esperas: si el código esperase, la ventana avanzaría en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        config(['catalog.providers.tmdb.rate_per_second' => 1]);
        RateLimiter::hit('catalog:tmdb', 60);
        $this->fakeMovie();
        $this->actingAsUser();

        $this->importar()->assertStatus(503)->assertJsonPath('error.code', 'catalog_unavailable');

        Sleep::assertNeverSlept();
        $this->assertSame(0, Item::query()->count());
        $this->assertNull(config('catalog.http.max_throttle_wait_seconds'));
    }

    public function test_si_la_espera_al_limite_cabe_en_el_maximo_espera_e_importa(): void
    {
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        config(['catalog.providers.tmdb.rate_per_second' => 1]);
        RateLimiter::hit('catalog:tmdb', 2);
        $this->fakeMovie();
        $this->actingAsUser();

        $this->importar()->assertStatus(201);

        Sleep::assertSleptTimes(1);
        $this->assertSame(1, Item::query()->count());
    }

    public function test_valida_la_categoria_y_el_external_id(): void
    {
        Http::fake();
        $this->actingAsUser();
        $this->createCategory('libros', 'Libros');

        $this->importar('tv:1399')->assertStatus(422)->assertJsonPath('error.code', 'validation_error');
        $this->importar('abc')->assertStatus(422)->assertJsonPath('error.code', 'validation_error');
        $this->postJson('/api/catalog/import', ['category' => 'peliculas'])->assertStatus(422)->assertJsonPath('error.code', 'validation_error');
        $this->importar('movie:603', 'libros')->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        Category::query()->where('slug', 'peliculas')->update(['is_active' => false]);
        $this->importar()->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        Http::assertNothingSent();
    }

    public function test_limita_a_cinco_importaciones_por_minuto_y_usuario(): void
    {
        Http::fake();
        $this->actingAsUser();
        $this->linkItem();

        for ($i = 0; $i < 5; $i++) {
            $this->importar()->assertOk();
        }

        $this->importar()
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After');
    }

    public function test_registra_en_el_log_quien_lo_pidio(): void
    {
        $this->fakeMovie();
        $user = $this->actingAsUser();
        Log::spy();

        $this->importar()->assertStatus(201);

        $this->assertLogged('bajo demanda', ['user_id' => $user->id, 'outcome' => 'created'], 'info');
    }

    public function test_destinos_no_admite_la_importacion_bajo_demanda(): void
    {
        Http::fake();
        $this->createCategory('destinos', 'Destinos');
        $this->actingAsUser();

        $this->importar('Q2807', 'destinos')->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        $this->assertSame(0, Item::query()->count());
        Http::assertNothingSent();
    }

    /**
     * Simula un worker que importa el mismo título y confirma su fila mientras dura nuestra transacción:
     * justo antes de insertar la fuente tmdb/movie:603 crea esa misma fuente apuntando a $owner.
     *
     * En el test todo va en la misma conexión, así que el rollback de nuestra transacción también deshace
     * la fila del "otro proceso", que en la realidad ya estaría confirmada: por eso se vuelve a crear tras
     * el primer rollback.
     */
    private function simulateConcurrentImport(Item $owner): void
    {
        $inserted = false;
        $restored = false;

        $createOwnerSource = fn () => ItemSource::query()->create([
            'item_id' => $owner->id,
            'provider' => 'tmdb',
            'external_id' => 'movie:603',
            'url' => 'https://www.themoviedb.org/movie/603',
            'is_primary' => true,
        ]);

        ItemSource::creating(function (ItemSource $source) use (&$inserted, $createOwnerSource): void {
            if ($inserted || $source->provider !== 'tmdb' || $source->external_id !== 'movie:603') {
                return;
            }

            $inserted = true; // antes de crear la del otro proceso, para no repetirlo con ella
            $createOwnerSource();
        });

        Event::listen(TransactionRolledBack::class, function () use (&$inserted, &$restored, $owner, $createOwnerSource): void {
            if (! $inserted || $restored) {
                return;
            }

            $restored = true;

            if (! ItemSource::query()->where('item_id', $owner->id)->where('provider', 'tmdb')->exists()) {
                $createOwnerSource();
            }
        });
    }

    public function test_una_fuente_creada_a_mitad_de_la_importacion_bajo_demanda_no_da_500_ni_duplica(): void
    {
        $owner = $this->createItem($this->peliculas);
        $this->simulateConcurrentImport($owner);
        $this->fakeMovie();
        $this->actingAsUser();

        $this->postJson('/api/catalog/import', ['category' => 'peliculas', 'external_id' => 'movie:603'])
            ->assertOk()
            ->assertJsonPath('data.item_id', $owner->id);

        $this->assertSame(1, Item::query()->count());
        $this->assertSame($owner->id, ItemSource::query()->where('provider', 'tmdb')->where('external_id', 'movie:603')->value('item_id'));
        $this->assertSame('Q83495', $owner->fresh()->wikidata_id);
    }

    public function test_el_job_tampoco_duplica_si_otro_proceso_crea_la_fuente_a_la_vez(): void
    {
        $owner = $this->createItem($this->peliculas);
        $this->simulateConcurrentImport($owner);
        $this->fakeMovie();

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');

        $this->assertSame(1, Item::query()->count());
        $this->assertSame($owner->id, ItemSource::query()->where('provider', 'tmdb')->where('external_id', 'movie:603')->value('item_id'));
    }
}

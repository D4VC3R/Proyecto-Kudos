<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\DownloadItemImagesJob;
use App\Jobs\Catalog\FetchNewCatalogItemsJob;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Jobs\Catalog\PurgeStaleCatalogItemsJob;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;
use UnexpectedValueException;

class ImportCatalogItemJobTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, FakesRemoteImages, RefreshDatabase;

    private const ALBUM = '760dd50e-70a3-38b9-8491-14497d2a59a1';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();

        $this->createCategory('peliculas', 'Películas');
        $this->createCategory('series', 'Series');
    }

    public function test_va_a_la_cola_catalog(): void
    {
        $this->assertSame('catalog', (new ImportCatalogItemJob('peliculas', 'movie:603'))->queue);
        $this->assertSame('catalog', (new DownloadItemImagesJob('id', []))->queue);
    }

    public function test_importa_una_pelicula_de_tmdb_y_encola_sus_imagenes(): void
    {
        Bus::fake([DownloadItemImagesJob::class]);
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json'))]);

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');

        $item = Item::query()->firstOrFail();
        $this->assertSame('Matrix', $item->name);
        $this->assertSame('tmdb', $item->description_source);
        $this->assertSame(0, $this->countRequests('wikidata.org') + $this->countRequests('wikipedia.org'));
        Bus::assertDispatched(DownloadItemImagesJob::class, fn ($job) => $job->itemId === $item->id && count($job->images) === 2);
    }

    public function test_una_pelicula_sin_sinopsis_y_con_eswiki_recibe_la_descripcion_de_wikipedia(): void
    {
        Bus::fake([DownloadItemImagesJob::class]);
        $movie = $this->fixture('catalog/tmdb/movie-550-overview-vacio-es.json');
        $movie['external_ids']['wikidata_id'] = 'Q190050';
        Http::fake([
            'api.themoviedb.org/3/movie/550*' => Http::response($movie),
            'www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/Q190050-eswiki.json')),
            'es.wikipedia.org/api/rest_v1/page/summary/*' => Http::response($this->fixture('catalog/wikipedia/summary-el-club-de-la-lucha.json')),
        ]);

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:550');

        $item = Item::query()->firstOrFail();
        $this->assertSame('wikipedia_es', $item->description_source);
        $this->assertSame('https://es.wikipedia.org/wiki/El_club_de_la_lucha', $item->description_url);
        $this->assertStringStartsWith('El club de la lucha es una película', $item->description);
        $this->assertSame('Q190050', $item->wikidata_id);
    }

    public function test_sin_eswiki_ni_descripcion_la_descripcion_queda_null_y_la_calidad_por_debajo_del_umbral(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->fakeHostResolver();
        $movie = $this->fixture('catalog/tmdb/movie-550-overview-vacio-es.json');
        $movie['external_ids']['wikidata_id'] = 'Q190050';
        Http::fake([
            'api.themoviedb.org/3/movie/550*' => Http::response($movie),
            'www.wikidata.org/w/api.php*' => Http::response($this->fixture('catalog/wikidata/Q190050-sin-eswiki-ni-descripcion-es.json')),
            'image.tmdb.org/*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']),
        ]);

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:550');

        $item = Item::query()->firstOrFail();
        $this->assertNull($item->description);
        $this->assertNull($item->description_source);
        $this->assertCount(1, $item->images); // el póster sí se descarga; la 550 no tiene fondo
        $this->assertLessThan((int) config('catalog.min_quality_for_discovery'), $item->quality_score);
    }

    public function test_resuelve_el_proveedor_por_la_categoria_aunque_compartan_la_clave_tmdb(): void
    {
        Bus::fake([DownloadItemImagesJob::class]);
        Http::fake([
            'api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json')),
            'api.themoviedb.org/3/tv/1399*' => Http::response($this->fixture('catalog/tmdb/tv-1399-es.json')),
        ]);

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');
        ImportCatalogItemJob::dispatchSync('series', 'tv:1399');

        $this->assertSame(2, Item::query()->count());
        $movie = Item::query()->whereHas('category', fn ($q) => $q->where('slug', 'peliculas'))->firstOrFail();
        $show = Item::query()->whereHas('category', fn ($q) => $q->where('slug', 'series'))->firstOrFail();
        $this->assertSame('movie:603', $movie->sources()->where('provider', 'tmdb')->value('external_id'));
        $this->assertSame('tv:1399', $show->sources()->where('provider', 'tmdb')->value('external_id'));
    }

    public function test_si_fetch_devuelve_null_desactiva_el_item_existente(): void
    {
        Bus::fake([DownloadItemImagesJob::class]);
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::sequence()
            ->push($this->fixture('catalog/tmdb/movie-603-es.json'))
            ->push($this->fixture('catalog/tmdb/not-found.json'), 404),
        ]);
        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');
        Log::spy();

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');

        $item = Item::withTrashed()->firstOrFail();
        $this->assertFalse($item->trashed());
        $this->assertSame(Item::STATUS_INACTIVE, $item->status);
        Bus::assertDispatchedTimes(DownloadItemImagesJob::class, 1);
        $this->assertLogged('404');
    }

    public function test_un_404_sin_item_existente_no_crea_nada(): void
    {
        Bus::fake([DownloadItemImagesJob::class]);
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/not-found.json'), 404)]);

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');

        $this->assertSame(0, Item::withTrashed()->count());
        Bus::assertNotDispatched(DownloadItemImagesJob::class);
    }

    public function test_importar_dos_veces_no_duplica_ni_vuelve_a_descargar_las_imagenes(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->fakeHostResolver();
        $png = $this->fakePng();
        Http::fake([
            'api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json')),
            // Una respuesta nueva por petición: el cuerpo en streaming de una respuesta reutilizada ya estaría consumido.
            'image.tmdb.org/*' => fn () => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');
        ImportCatalogItemJob::dispatchSync('peliculas', 'movie:603');

        $item = Item::query()->firstOrFail();
        $this->assertSame(1, Item::query()->count());
        $this->assertSame(2, $item->sources()->count());
        $this->assertCount(2, $item->images);
        $this->assertSame(2, $this->countRequests('image.tmdb.org')); // las dos imágenes, solo la primera vez
    }

    public function test_importar_dos_veces_un_album_no_lo_duplica_y_trae_la_descripcion_de_wikipedia(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->fakeHostResolver();
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $this->createCategory('musica', 'Música');
        $png = $this->fakePng();
        Http::fake($this->albumSources([
            // La comprobación de la portada y su descarga van a la misma dirección.
            'coverartarchive.org/*' => fn () => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]));

        ImportCatalogItemJob::dispatchSync('musica', self::ALBUM);
        ImportCatalogItemJob::dispatchSync('musica', self::ALBUM);

        $item = Item::query()->sole();
        $this->assertSame('La ley innata', $item->name);
        $this->assertSame('wikipedia_es', $item->description_source);
        $this->assertStringStartsWith('La ley innata es el título del décimo álbum', $item->description);
        $this->assertEqualsCanonicalizing(['musicbrainz', 'wikidata'], $item->sources()->pluck('provider')->all());
        $this->assertCount(1, $item->images);
        $this->assertSame('© titular de derechos', $item->images[0]['license']);
        $this->assertSame('https://musicbrainz.org/release-group/'.self::ALBUM, $item->images[0]['source_url']);
        $this->assertSame(3, $this->countRequests('coverartarchive.org')); // una comprobación por importación y una sola descarga
    }

    public function test_un_album_sin_portada_se_importa_sin_imagen(): void
    {
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $this->createCategory('musica', 'Música');
        Http::fake($this->albumSources(['coverartarchive.org/*' => Http::response('', 404)]));

        ImportCatalogItemJob::dispatchSync('musica', self::ALBUM);

        $this->assertSame([], Item::query()->sole()->images);
    }

    #[TestWith([1, 60])]
    #[TestWith([5, 300])]
    public function test_una_fuente_saturada_devuelve_el_job_a_la_cola_con_una_espera_creciente(int $attempt, int $delay): void
    {
        $this->createCategory('musica', 'Música');
        Http::fake($this->albumSources(['musicbrainz.org/ws/2/release-group/*' => Http::response('', 503)]));

        $job = (new ImportCatalogItemJob('musica', self::ALBUM))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;
        app()->call([$job, 'handle']);

        $job->assertReleased($delay);
        $job->assertNotFailed();
        Sleep::assertNeverSlept();
        $this->assertSame(0, Item::query()->count());
    }

    public function test_el_mismo_titulo_encolado_dos_veces_da_un_solo_job(): void
    {
        Queue::fake();

        ImportCatalogItemJob::dispatch('peliculas', 'movie:603');
        ImportCatalogItemJob::dispatch('peliculas', 'movie:603');
        ImportCatalogItemJob::dispatch('series', 'tv:1399');

        Queue::assertPushed(ImportCatalogItemJob::class, 2);
        $this->assertSame(1, Queue::pushed(ImportCatalogItemJob::class)
            ->filter(fn (ImportCatalogItemJob $job) => $job->externalId === 'movie:603')
            ->count());
    }

    public function test_una_respuesta_inesperada_del_proveedor_falla_sin_reintentos(): void
    {
        // Sin "id": AbstractTmdbProvider::fetch() no entiende la respuesta y lanza UnexpectedValueException.
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response(['title' => 'Matrix'])]);

        $job = (new ImportCatalogItemJob('peliculas', 'movie:603'))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        $job->assertFailedWith(UnexpectedValueException::class);
        $job->assertNotReleased();
        $this->assertSame(0, Item::query()->count());
    }

    public function test_una_categoria_sin_proveedor_falla_sin_reintentos(): void
    {
        Http::fake();

        $job = (new ImportCatalogItemJob('libros', '123'))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        $job->assertFailedWith(InvalidArgumentException::class);
        Http::assertNothingSent();
    }

    public function test_el_candado_de_unicidad_va_por_categoria_y_external_id(): void
    {
        $this->assertSame('peliculas:movie:603', (new ImportCatalogItemJob('peliculas', 'movie:603'))->uniqueId());
    }

    public function test_retry_after_de_la_cola_supera_el_timeout_de_los_jobs_del_catalogo(): void
    {
        $maxTimeout = max(
            (new ImportCatalogItemJob('peliculas', 'movie:603'))->timeout,
            (new FetchNewCatalogItemsJob('peliculas', 1))->timeout,
            (new DownloadItemImagesJob('id', []))->timeout,
            (new PurgeStaleCatalogItemsJob([]))->timeout,
        );

        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $maxTimeout);
        $this->assertLessThan((int) config('queue.connections.redis.retry_after'), $maxTimeout);
    }
}

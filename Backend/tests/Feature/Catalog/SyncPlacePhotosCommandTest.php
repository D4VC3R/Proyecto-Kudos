<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\SyncPlacePhotosJob;
use App\Models\Category;
use App\Models\Item;
use App\Services\Media\MediaStorage;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

class SyncPlacePhotosCommandTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, RefreshDatabase;

    private const FILE_PAGE = 'https://commons.wikimedia.org/wiki/File:';

    private Category $places;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Storage::fake(MediaStorage::DISK);

        $this->places = $this->createCategory('destinos', 'Destinos');
    }

    private function place(array $attrs = [], ?string $cover = 'Portada.jpg'): Item
    {
        return $this->createItem($this->places, [
            'wikidata_id' => 'Q2807',
            'attributes' => ['kind' => 'ciudad', 'coordinates' => ['lat' => 40.4169, 'lng' => -3.7033]],
            'images' => $cover === null ? [] : [['source_url' => self::FILE_PAGE.$cover, 'variants' => ['thumb' => 'a-thumb.webp', 'banner' => 'a-banner.webp']]],
            ...$attrs,
        ]);
    }

    /** Una foto de Commons; por defecto, un paisaje publicable con distintivo de calidad y autor propio. */
    private function photo(string $title, array $info = [], array $meta = []): array
    {
        $file = str_replace(' ', '_', $title);

        return ['title' => "File:{$title}", 'imageinfo' => [[
            'width' => 4000, 'height' => 2500, 'mime' => 'image/jpeg', 'user' => "Autor de {$title}",
            'thumburl' => "https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/{$file}/1280px-{$file}?utm_source=api",
            'descriptionurl' => self::FILE_PAGE.$file,
            'extmetadata' => collect(['LicenseShortName' => 'CC BY-SA 4.0', 'Assessments' => 'quality', 'Categories' => 'Madrid', ...$meta])
                ->map(fn (string $value) => ['value' => $value])->all(),
            ...$info,
        ]]];
    }

    /**
     * Commons con esas fotos en cada búsqueda y, como portada actual, $cover (null: ya no existe).
     *
     * @param  Closure(string): list<array<string, mixed>>  $search
     * @param  array<string, mixed>|(Closure(): array<string, mixed>)|null  $cover
     */
    private function fakeCommons(Closure $search, array|Closure|null $cover = null): void
    {
        $jpeg = $this->jpeg();

        Http::fake([
            'www.wikidata.org/*' => $this->wikidataEntities(['Q2807' => 'Q2807-madrid', 'Q29' => 'Q29-espana']),
            'commons.wikimedia.org/w/api.php*' => fn (Request $request) => Http::response(['query' => ['pages' => isset($request['gsrsearch'])
                ? collect($search($request['gsrsearch']))->map(fn (array $photo, int $index) => [...$photo, 'index' => $index + 1])->all()
                : array_filter([value($cover)]),
            ]]),
            'commons.wikimedia.org/wiki/Special:FilePath/*' => fn () => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    private function jpeg(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(1280, 800));

        return (string) ob_get_clean();
    }

    /** @return list<string> títulos de la galería guardada */
    private function galleryOf(Item $item): array
    {
        return array_map(
            fn (array $photo) => str_replace('_', ' ', substr($photo['source_url'], strlen(self::FILE_PAGE))),
            $item->fresh()->gallery ?? [],
        );
    }

    public function test_encola_los_destinos_activos_con_coordenadas_que_no_tienen_galeria_o_la_tienen_antigua(): void
    {
        config(['catalog.places.photos.batch' => 2]);
        $old = $this->place(['wikidata_id' => 'Q1', 'gallery_synced_at' => now()->subDays(181)]);
        $pending = $this->place(['wikidata_id' => 'Q2', 'popularity' => 1]);
        $popular = $this->place(['wikidata_id' => 'Q3', 'popularity' => 9]);
        $this->place(['wikidata_id' => 'Q4', 'gallery_synced_at' => now()->subDays(179)]);
        $this->place(['wikidata_id' => 'Q5', 'status' => Item::STATUS_INACTIVE]);
        $this->place(['wikidata_id' => 'Q6', 'attributes' => ['kind' => 'ciudad']]);
        $this->createItem($this->createCategory());
        Queue::fake();

        $this->artisan('catalog:sync-place-photos')->assertSuccessful();

        Queue::assertPushedOn('catalog', SyncPlacePhotosJob::class);
        $this->assertSame([$popular->id, $pending->id], Queue::pushed(SyncPlacePhotosJob::class)->pluck('itemId')->all());
        $this->assertSame([0, 30], Queue::pushed(SyncPlacePhotosJob::class)->pluck('delay')->all());

        Item::query()->whereKey([$popular->id, $pending->id])->update(['gallery_synced_at' => now()]);
        $this->artisan('catalog:sync-place-photos')->assertSuccessful();
        $this->assertSame($old->id, Queue::pushed(SyncPlacePhotosJob::class)->last()->itemId);
    }

    public function test_guarda_la_galeria_enlazada_con_su_credito_sin_tocar_el_resto_de_la_ficha(): void
    {
        $this->fakeCommons(fn () => [$this->photo('Gran Via.jpg')], $this->photo('Portada.jpg'));
        $item = $this->place();
        $this->travel(1)->hours();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $fresh = $item->fresh();
        $this->assertEquals([[
            'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/Gran_Via.jpg/500px-Gran_Via.jpg',
            'large' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/Gran_Via.jpg/1280px-Gran_Via.jpg',
            'license' => 'CC BY-SA 4.0',
            'author' => 'Autor de Gran Via.jpg',
            'source_url' => self::FILE_PAGE.'Gran_Via.jpg',
        ]], $fresh->gallery);
        $this->assertEquals($item->images, $fresh->images);
        $this->assertEquals($item->updated_at->startOfSecond(), $fresh->updated_at);
        $this->assertEquals(now()->startOfSecond(), $fresh->gallery_synced_at);
        $this->assertNull($fresh->discarded_photos);
    }

    public function test_una_ciudad_alterna_paisajes_y_monumentos_de_su_alrededor(): void
    {
        $this->fakeCommons(fn (string $query) => match (true) {
            str_starts_with($query, 'nearcoord:10km,40.4169,-3.7033 skyline') => [$this->photo('Azoteas.jpg'), $this->photo('Horizonte nevado.jpg'), $this->photo('Rascacielos.jpg')],
            str_starts_with($query, 'nearcoord:10km,40.4169,-3.7033 monument') => [$this->photo('Cibeles.jpg'), $this->photo('Puerta de Toledo.jpg'), $this->photo('Templo egipcio.jpg')],
            default => [],
        }, $this->photo('Portada.jpg'));
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Azoteas.jpg', 'Cibeles.jpg', 'Horizonte nevado.jpg', 'Puerta de Toledo.jpg', 'Rascacielos.jpg'], $this->galleryOf($item));
    }

    public function test_van_primero_las_imagenes_destacadas_que_ensenan_el_lugar(): void
    {
        $this->fakeCommons(fn (string $query) => str_contains($query, 'incategory:"Featured pictures on Wikimedia Commons"')
            ? [$this->photo('Urraca.jpg', meta: ['Categories' => 'Pica pica in Madrid']), $this->photo('Palacio Real.jpg', meta: ['Categories' => 'Featured pictures of palaces'])]
            : [$this->photo('Azoteas.jpg')], $this->photo('Portada.jpg'));
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Palacio Real.jpg', 'Azoteas.jpg'], $this->galleryOf($item));
    }

    public function test_un_pais_busca_en_un_radio_segun_su_superficie_sin_las_fotos_de_los_vecinos_y_despues_por_el_nombre(): void
    {
        $this->fakeCommons(fn (string $query) => str_starts_with($query, 'nearcoord:')
            ? [$this->photo('Lagos de Spain y Portugal.jpg', meta: ['Categories' => 'Lakes in Portugal'])]
            : []);
        $item = $this->place(['wikidata_id' => 'Q29', 'attributes' => ['kind' => 'país', 'area' => 505990, 'coordinates' => ['lat' => 40.2, 'lng' => -3.5]]]);

        SyncPlacePhotosJob::dispatchSync($item->id);

        $searches = Http::recorded(fn (Request $request) => isset($request['gsrsearch']))->map(fn (array $pair) => $pair[0]['gsrsearch'])->values()->all();
        $this->assertSame([
            'nearcoord:522km,40.2,-3.5 "Spain" incategory:"Featured pictures on Wikimedia Commons" filetype:bitmap',
            'nearcoord:522km,40.2,-3.5 "Spain" landscape filetype:bitmap',
            '"Spain" landscape filetype:bitmap',
        ], $searches);
        $this->assertSame([], $item->fresh()->gallery);
        $this->assertNotNull($item->fresh()->gallery_synced_at);
    }

    #[TestWith([['mime' => 'image/png']])]
    #[TestWith([['width' => 1500, 'height' => 1000]])]
    #[TestWith([['width' => 2500, 'height' => 4000]])]
    #[TestWith([['width' => 9000, 'height' => 2500]])]
    #[TestWith([[], ['Categories' => 'Satellite pictures of Madrid|Madrid']])]
    #[TestWith([[], ['Categories' => 'Maps of Madrid']])]
    #[TestWith([[], ['Categories' => 'People of Madrid']])]
    #[TestWith([[], ['AttributionRequired' => 'true', 'LicenseShortName' => '']])]
    #[TestWith([[], [], 'Flag of Madrid.jpg'])]
    #[TestWith([[], [], 'Madrid en 1905.jpg'])]
    public function test_descarta_lo_que_no_es_una_foto_apaisada_y_publicable_del_lugar(array $info = [], array $meta = [], string $title = 'Otra.jpg'): void
    {
        $this->fakeCommons(fn () => [$this->photo($title, $info, $meta), $this->photo('Buena.jpg')], $this->photo('Portada.jpg'));
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Buena.jpg'], $this->galleryOf($item));
    }

    public function test_por_el_nombre_descarta_las_fotos_de_otro_lugar(): void
    {
        $this->fakeCommons(fn (string $query) => str_starts_with($query, 'nearcoord:') ? [] : [
            $this->photo('Skyline.jpg', meta: ['Categories' => 'Madrid, Iowa']),
            $this->photo('Tren a Madrid.jpg', meta: ['Categories' => 'Madrid Atocha|Getafe']),
            $this->photo('Castillo.jpg', meta: ['Categories' => 'Castles in the province of Madrid']),
            $this->photo('Azoteas.jpg', meta: ['Categories' => '2017 in Spain|Skylines of Madrid']),
        ], $this->photo('Portada.jpg'));
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Azoteas.jpg'], $this->galleryOf($item));
    }

    public function test_un_destino_sin_portada_no_recibe_la_de_otro_que_contiene_su_nombre(): void
    {
        Http::fake(['www.wikidata.org/*' => Http::response(['entities' => ['Q695' => ['id' => 'Q695', 'labels' => ['en' => ['value' => 'Palau']]]]])]);
        $this->fakeCommons(fn (string $query) => str_starts_with($query, 'nearcoord:') ? [] : [
            $this->photo('Blick vom Palau Nacional Barcelona 2013.jpg', meta: ['Categories' => 'Views from Palau Nacional|Landscapes of Barcelona']),
            $this->photo('Tremp. Paisatge des de Palau de Noguera 1.jpg', meta: ['Categories' => 'Palau de Noguera']),
        ]);
        $item = $this->place(['wikidata_id' => 'Q695', 'attributes' => ['kind' => 'país', 'coordinates' => ['lat' => 7.5, 'lng' => 134.6]]], cover: null);

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame([], $item->fresh()->images);
        $this->assertSame([], $item->fresh()->gallery);
        $this->assertNotNull($item->fresh()->gallery_synced_at);
    }

    public function test_prefiere_las_que_tienen_distintivo_y_no_repite_tomas_ni_autor(): void
    {
        $same = ['Artist' => 'Ana Autora'];
        $this->fakeCommons(fn (string $query) => str_contains($query, 'skyline') ? [
            $this->photo('Sin distintivo.jpg', meta: ['Assessments' => '']),
            $this->photo('Gran Via 01.jpg', meta: $same),
            $this->photo('Gran Via 02.jpg'),
            $this->photo('Cibeles.jpg', meta: $same),
            $this->photo('Templo egipcio.jpg', meta: $same),
            $this->photo('Azoteas nevadas.jpg'),
            $this->photo('Palacio de Comunicaciones - Fachada principal.jpg'),
            $this->photo('Palacio de Comunicaciones - Escalera.jpg'),
            $this->photo('Rascacielos.jpg'),
        ] : [], $this->photo('Portada.jpg'));
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Gran Via 01.jpg', 'Cibeles.jpg', 'Azoteas nevadas.jpg', 'Palacio de Comunicaciones - Fachada principal.jpg', 'Rascacielos.jpg'], $this->galleryOf($item));
    }

    public function test_si_faltan_fotos_completa_con_las_del_mismo_autor_sin_repetir_ninguna(): void
    {
        $photos = ['大慈阁.jpg', 'Cibeles.jpg', 'Azoteas nevadas.jpg'];
        $this->fakeCommons(
            fn () => array_map(fn (string $title) => $this->photo($title, meta: ['Artist' => 'Ana Autora']), $photos),
            $this->photo('Portada.jpg'),
        );
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame($photos, $this->galleryOf($item));
    }

    public function test_no_repite_la_portada_los_lugares_de_interes_ni_las_descartadas(): void
    {
        $photos = ['Portada.jpg', 'Museo.jpg', 'Descartada.jpg', 'Cibeles.jpg'];
        $this->fakeCommons(fn () => array_map($this->photo(...), $photos), $this->photo('Portada.jpg'));
        $item = $this->place([
            'landmarks' => [['name' => 'Museo', 'source_url' => self::FILE_PAGE.'Museo.jpg']],
            'discarded_photos' => [self::FILE_PAGE.'Descartada.jpg'],
        ]);

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Cibeles.jpg'], $this->galleryOf($item));
    }

    /** Las portadas que se cambian: de satélite, pequeñas (por otra con distintivo), borradas de Commons o ninguna. */
    #[TestWith([['Satelite.jpg', [], ['Categories' => 'Satellite pictures of Spain']]])]
    #[TestWith([['Pequena.jpg', ['width' => 604, 'height' => 412]]])]
    #[TestWith([null])]
    #[TestWith([null, null])]
    public function test_cambia_una_portada_mala_y_no_la_vuelve_a_usar(?array $cover, ?string $current = 'Portada.jpg'): void
    {
        $this->fakeCommons(
            fn () => [$this->photo('Sin distintivo.jpg', meta: ['Assessments' => '']), $this->photo('Cibeles.jpg')],
            $cover !== null ? $this->photo(...$cover) : null,
        );
        $item = $this->place(cover: $current);

        SyncPlacePhotosJob::dispatchSync($item->id);

        $fresh = $item->fresh();
        $this->assertSame(self::FILE_PAGE.'Cibeles.jpg', $fresh->images[0]['source_url']);
        $this->assertSame('Autor de Cibeles.jpg', $fresh->images[0]['author']);
        Storage::disk(MediaStorage::DISK)->assertExists($fresh->images[0]['variants']['banner']);
        $this->assertSame(['Sin distintivo.jpg'], $this->galleryOf($item));
        $this->assertSame($current !== null ? [self::FILE_PAGE.$current] : null, $fresh->discarded_photos);
    }

    #[TestWith(['Madrid'])]
    #[TestWith(['Ljubljana Castle|Buildings with flags in Slovenia'])]
    #[TestWith(['Santa Clara, Cuba|Photos from the book «Cuba»'])]
    public function test_una_portada_buena_o_puesta_por_un_admin_se_queda(string $categories): void
    {
        $this->fakeCommons(
            fn () => [$this->photo('Cibeles.jpg')],
            $this->photo('Portada.jpg', ['width' => 1024, 'height' => 587], ['Categories' => $categories]),
        );
        $good = $this->place();
        $byAdmin = $this->place(['wikidata_id' => 'Q29', 'images' => [['variants' => ['thumb' => 'a.webp', 'banner' => 'b.webp']]]]);

        SyncPlacePhotosJob::dispatchSync($good->id);
        SyncPlacePhotosJob::dispatchSync($byAdmin->id);

        $this->assertEquals($good->images, $good->fresh()->images);
        $this->assertEquals($byAdmin->images, $byAdmin->fresh()->images);
        $this->assertSame(['Cibeles.jpg'], $this->galleryOf($byAdmin));
    }

    public function test_una_portada_pequena_no_se_cambia_por_una_sin_distintivo(): void
    {
        $this->fakeCommons(fn () => [$this->photo('Cibeles.jpg', meta: ['Assessments' => ''])], $this->photo('Portada.jpg', ['width' => 604, 'height' => 412]));
        $item = $this->place();

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertEquals($item->images, $item->fresh()->images);
    }

    /** El descarte llega durante la consulta de la portada: de una foto de la galería, de la portada o de su sustituta. */
    #[TestWith(['Cibeles.jpg', 'Madrid', 'Portada.jpg', ['Retiro.jpg']])]
    #[TestWith(['Portada.jpg', 'Madrid', 'Cibeles.jpg', ['Retiro.jpg']])]
    #[TestWith(['Cibeles.jpg', 'Satellite pictures of Spain', 'Retiro.jpg', []])]
    public function test_una_foto_descartada_con_el_job_a_medias_no_vuelve(string $discarded, string $coverCategories, string $cover, array $gallery): void
    {
        $item = $this->place();
        $this->fakeCommons(fn () => [$this->photo('Cibeles.jpg'), $this->photo('Retiro.jpg')], function () use ($item, $discarded, $coverCategories) {
            $fresh = $item->fresh();
            $fresh->update(['discarded_photos' => array_values(array_unique([...$fresh->discarded_photos ?? [], self::FILE_PAGE.$discarded]))]);

            return $this->photo('Portada.jpg', meta: ['Categories' => $coverCategories]);
        });

        $job = (new SyncPlacePhotosJob($item->id))->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        $job->assertReleased(60);
        $this->assertNull($item->fresh()->gallery_synced_at);
        $this->assertNotContains($discarded, $this->galleryOf($item));

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(self::FILE_PAGE.$cover, $item->fresh()->images[0]['source_url']);
        $this->assertSame($gallery, $this->galleryOf($item));
        $this->assertNotNull($item->fresh()->gallery_synced_at);
    }

    public function test_una_portada_descartada_sin_otra_que_poner_se_quita(): void
    {
        $this->fakeCommons(fn () => []);
        $item = $this->place(['discarded_photos' => [self::FILE_PAGE.'Portada.jpg']]);

        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame([], $item->fresh()->images);
    }

    public function test_con_el_buscador_saturado_se_reintenta_sin_repetir_la_busqueda_que_ya_respondio(): void
    {
        $busy = true;
        Http::fake([
            'www.wikidata.org/*' => $this->wikidataEntities(['Q2807' => 'Q2807-madrid']),
            'commons.wikimedia.org/w/api.php*' => function (Request $request) use (&$busy) {
                return Http::response(match (true) {
                    $busy && str_contains($request['gsrsearch'] ?? '', 'monument') => ['error' => ['code' => 'cirrussearch-too-busy-error', 'info' => 'Search is currently too busy.']],
                    default => ['query' => ['pages' => [[...$this->photo('Cibeles.jpg'), 'index' => 1]]]],
                });
            },
        ]);
        $item = $this->place();
        $job = (new SyncPlacePhotosJob($item->id))->withFakeQueueInteractions();
        $otherJob = (new SyncPlacePhotosJob($this->place(['wikidata_id' => 'Q29'])->id))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        $job->assertReleased();
        $this->assertNull($item->fresh()->gallery_synced_at);

        // La pausa es de todos: otro destino se aplaza sin preguntar, aunque el buscador ya responda.
        $busy = false;
        $requests = Http::recorded()->count();
        app()->call([$otherJob, 'handle']);

        $otherJob->assertReleased();
        Http::assertSentCount($requests);

        $this->travel(5)->minutes();
        SyncPlacePhotosJob::dispatchSync($item->id);

        $this->assertSame(['Cibeles.jpg'], $this->galleryOf($item));
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request['gsrsearch'] ?? '', 'nearcoord:10km,40.4169,-3.7033 skyline')));
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), 'wikidata.org')));
    }

    public function test_un_429_deja_en_pausa_a_todos_los_destinos_lo_que_pide_wikimedia(): void
    {
        $limited = true;
        Http::fake(['commons.wikimedia.org/w/api.php*' => function (Request $request) use (&$limited) {
            return $limited && isset($request['titles']) ? Http::response('', 429, ['Retry-After' => '600']) : null;
        }]);
        $this->fakeCommons(fn () => [$this->photo('Cibeles.jpg')], $this->photo('Portada.jpg'));
        $limitedJob = (new SyncPlacePhotosJob($this->place()->id))->withFakeQueueInteractions();
        $other = $this->place(['wikidata_id' => 'Q29']);
        $otherJob = (new SyncPlacePhotosJob($other->id))->withFakeQueueInteractions();

        $this->app->call([$limitedJob, 'handle']);
        $limited = false;
        $requests = Http::recorded()->count();
        $this->app->call([$otherJob, 'handle']);

        $limitedJob->assertReleased();
        $otherJob->assertReleased();
        $this->assertGreaterThanOrEqual(600, min($limitedJob->job->releaseDelay, $otherJob->job->releaseDelay));
        Http::assertSentCount($requests);

        $this->travel(10)->minutes();
        SyncPlacePhotosJob::dispatchSync($other->id);

        $this->assertSame(['Cibeles.jpg'], $this->galleryOf($other));
    }

    public function test_un_job_que_mata_al_worker_no_se_repite_sin_limite(): void
    {
        Queue::connection('database')->push(new SyncPlacePhotosJob($this->place()->id));

        $payload = json_decode(DB::table('jobs')->value('payload'), true);

        $this->assertSame(3, $payload['maxExceptions']);
        $this->assertTrue($payload['countCrashesAsExceptions']);
    }

    public function test_sin_tiempo_para_otro_turno_el_destino_queda_pendiente_sin_error(): void
    {
        Http::fake(['commons.wikimedia.org/*' => Http::response('', 429)]);
        $this->fakeCommons(fn () => []);
        $item = $this->place();
        $job = (new SyncPlacePhotosJob($item->id))->withFakeQueueInteractions();
        $this->travel(10)->hours();

        $this->app->call([$job, 'handle']);

        $job->assertNotReleased();
        $job->assertNotFailed();
        $this->assertNull($item->fresh()->gallery_synced_at);
    }
}

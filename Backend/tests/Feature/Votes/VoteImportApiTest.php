<?php

namespace Tests\Feature\Votes;

use App\Jobs\Catalog\DownloadItemImagesJob;
use App\Jobs\ImportVotesJob;
use App\Jobs\MatchVoteImportJob;
use App\Jobs\RecalculateItemStatsJob;
use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class VoteImportApiTest extends TestCase
{
    use BuildsVoteFiles, CreatesItems, FakesVoteImportSources, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSources();
        $this->user = $this->actingAsUser();
        Bus::fake([DownloadItemImagesJob::class]);
    }

    private function upload(UploadedFile $file, array $data = []): TestResponse
    {
        return $this->postJson('/api/imports', ['file' => $file] + $data);
    }

    private function uploadedImport(string $csv): VoteImport
    {
        return VoteImport::query()->findOrFail($this->upload($this->csvFile($csv))->assertCreated()->json('data.id'));
    }

    /** Importación lista para confirmar con un CSV genérico, a partir de los títulos del catálogo y su nota de 0 a 10. */
    private function readyImport(string $rows): VoteImport
    {
        $this->fakeSources();

        return tap($this->uploadedImport("titulo,nota\n".$rows), fn (VoteImport $import) => $this->assertSame('ready', $import->status));
    }

    private function item(string $name, array $attrs = []): Item
    {
        return $this->createItem($this->categories['peliculas'], ['name' => $name] + $attrs);
    }

    /** @return array{VoteImport, MatchVoteImportJob} Importación de dos filas sin buscar: la búsqueda de la primera da siempre 503 */
    private function searchWithFailingRow(): array
    {
        Queue::fake([MatchVoteImportJob::class]);
        $this->fakeSources(
            find: ['tt0000002' => ['movie_results' => [$this->movie(2, 'Dos', 'Two', 1999)]]],
            failingPaths: ['/find/tt0000001'],
        );
        $import = $this->uploadedImport("Const,Your Rating,Title\ntt0000001,9,One\ntt0000002,8,Two\n");

        return [$import, (new MatchVoteImportJob($import->id))->withFakeQueueInteractions()];
    }

    /** @return array{VoteImport, ImportVotesJob} Importación confirmada de dos títulos nuevos: la ficha del primero da siempre 503 */
    private function importWithFailingTitle(): array
    {
        $this->fakeSources(find: [
            'tt0000001' => ['movie_results' => [$this->movie(1, 'Uno', 'One', 1999)]],
            'tt0000002' => ['movie_results' => [$this->movie(2, 'Dos', 'Two', 1999)]],
        ], failingPaths: ['/3/movie/1']);
        $import = $this->uploadedImport("Const,Your Rating,Title,Title Type\ntt0000001,9,One,Movie\ntt0000002,8,Two,Movie\n");
        $import->update(['status' => VoteImport::STATUS_IMPORTING]);

        return [$import, (new ImportVotesJob($import->id))->withFakeQueueInteractions()];
    }

    public function test_importa_la_exportacion_de_imdb_de_principio_a_fin(): void
    {
        $this->fakeSources(
            find: [
                'tt0133093' => ['movie_results' => [$this->movie(603, 'Matrix', 'The Matrix', 1999)], 'tv_results' => []],
            ],
        );

        $id = $this->upload($this->voteFixture('imdb.csv'))
            ->assertCreated()
            ->assertJsonPath('data.source', 'imdb')
            ->assertJsonPath('data.can_change_scale', false)
            ->json('data.id');

        $this->getJson("/api/imports/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.new_items', 1)
            ->assertJson(['data' => ['counts' => ['total' => 4, 'episodes' => 1, 'pending' => 0, 'found' => 1, 'not_found' => 2]]]);
        $this->assertSame(0, Vote::query()->count());

        $this->postJson("/api/imports/{$id}/confirm")->assertOk();

        $this->getJson("/api/imports/{$id}")
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.created_items', 1)
            ->assertJson(['data' => ['counts' => ['found' => 0, 'imported' => 1, 'not_found' => 2]]]);
        $vote = Vote::query()->with('item')->sole();
        $this->assertSame(['Matrix', 90, Vote::TYPE_VOTE], [$vote->item->name, $vote->rating, $vote->type]);
        $this->assertNotNull($vote->imported_at);
        $this->assertSame(1, $vote->item->vote_count);
        $this->assertSame(0, VoteImportRow::query()->count());
    }

    public function test_si_no_reconoce_las_columnas_las_devuelve_y_acepta_las_elegidas(): void
    {
        $this->fakeSources();
        $file = $this->csvFile("Obra,Veredicto\nMatrix,9\n");

        $this->upload($file)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'columns_not_recognized')
            ->assertJsonPath('error.details', ['columns' => ['Obra', 'Veredicto'], 'sample' => [['Matrix', '9']]]);
        $this->assertSame(0, VoteImport::query()->count());

        $this->upload($file, ['columns' => ['title' => 0, 'rating' => 0]])->assertJsonValidationErrors('columns.rating', 'error.details');
        $this->upload($file, ['columns' => ['title' => 0, 'rating' => 1]])->assertCreated();
    }

    public function test_rechaza_un_archivo_demasiado_grande(): void
    {
        $this->upload(UploadedFile::fake()->create('notas.csv', 5121))->assertUnprocessable()->assertJsonPath('error.details.file.0', 'El archivo no puede superar los 5 MB.');
    }

    public function test_solo_su_dueno_ve_y_gestiona_una_importacion(): void
    {
        $import = $this->readyImport("Matrix,9\n");
        $this->actingAsUser();

        $this->getJson('/api/imports')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/imports/{$import->id}")->assertNotFound();
        $this->getJson("/api/imports/{$import->id}/rows?status=not_found")->assertNotFound();
        $this->patchJson("/api/imports/{$import->id}", ['scale' => 10])->assertNotFound();
        $this->postJson("/api/imports/{$import->id}/confirm")->assertNotFound();
        $this->deleteJson("/api/imports/{$import->id}")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/imports')->assertUnauthorized();
    }

    public function test_solo_hay_una_importacion_en_curso_por_usuario(): void
    {
        $import = $this->readyImport("Matrix,9\n");
        $this->getJson('/api/imports')->assertJsonPath('data.0.id', $import->id);

        $this->upload($this->csvFile("titulo,nota\nHades,9\n"))->assertConflict();

        $this->deleteJson("/api/imports/{$import->id}")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(0, VoteImportRow::query()->count());
        $this->upload($this->csvFile("titulo,nota\nHades,9\n"))->assertCreated();
    }

    public function test_permite_cinco_importaciones_al_dia_sin_contar_los_archivos_rechazados(): void
    {
        $this->upload($this->csvFile('nada'))->assertUnprocessable();

        foreach (range(1, 5) as $i) {
            $this->deleteJson("/api/imports/{$this->readyImport("Matrix,9\n")->id}")->assertOk();
        }

        $this->upload($this->csvFile("titulo,nota\nHades,9\n"))->assertTooManyRequests();
        $this->travel(1)->days();
        $this->upload($this->csvFile("titulo,nota\nHades,9\n"))->assertCreated();
    }

    public function test_se_elige_entre_las_candidatas_de_una_fila_dudosa(): void
    {
        $old = $this->item('Drácula', ['released_at' => '1931-02-12']);
        $new = $this->item('Drácula', ['released_at' => '1992-11-13']);
        $import = $this->readyImport("Dracula,9\nDrácula,8\n");

        $rows = $this->getJson("/api/imports/{$import->id}/rows?status=doubtful")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data.0.candidates')
            ->json('data');
        $position = array_search($new->id, array_column($rows[0]['candidates'], 'item_id'), true);

        $this->patchJson("/api/imports/{$import->id}", ['choices' => [
            ['row' => $rows[0]['row'], 'candidate' => $position],
            ['row' => $rows[1]['row'], 'candidate' => null],
        ]])->assertOk()->assertJson(['data' => ['counts' => ['found' => 1, 'doubtful' => 0, 'not_found' => 1]]]);
        $this->getJson("/api/imports/{$import->id}/rows?status=found")->assertJsonPath('data.0.match.year', 1992);

        // Se puede cambiar de opinión, pero no elegir lo que no se ha ofrecido.
        $this->patchJson("/api/imports/{$import->id}", ['choices' => [['row' => 2, 'candidate' => 5]]])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['choices' => [['row' => 99999999, 'candidate' => 0]]])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['choices' => [['row' => 2, 'candidate' => 1 - $position]]])->assertOk();

        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();
        $this->assertEquals([$new->id => 90, $old->id => 80], Vote::query()->get()->pluck('rating', 'item_id')->all());
    }

    public function test_una_candidata_ya_valorada_o_retirada_no_se_importa(): void
    {
        $rated = $this->item('Drácula');
        $retired = $this->item('Drácula');
        $import = $this->readyImport("Dracula,9\nDrácula,8\n");
        Vote::factory()->create(['user_id' => $this->user->id, 'item_id' => $rated->id, 'type' => Vote::TYPE_VOTE, 'rating' => 20]);
        $retired->update(['status' => Item::STATUS_INACTIVE]);
        $candidates = array_column($import->rows()->first()->candidates, 'item_id');

        $this->patchJson("/api/imports/{$import->id}", ['choices' => [
            ['row' => 1, 'candidate' => array_search($rated->id, $candidates, true)],
            ['row' => 2, 'candidate' => array_search($retired->id, $candidates, true)],
        ]])->assertOk()->assertJson(['data' => ['counts' => ['already_rated' => 1, 'not_found' => 1]]]);
    }

    public function test_lista_las_encontradas_con_el_titulo_de_kudos_y_la_nota_que_se_guardara(): void
    {
        $item = $this->item('Amélie', [
            'original_title' => 'Le Fabuleux Destin d\'Amélie Poulain', 'released_at' => '2001-04-25',
            'images' => [['variants' => ['thumb' => 'items/amelie-thumb.webp']]],
        ]);
        $import = $this->readyImport("Le Fabuleux Destin d'Amelie Poulain,3.5\nNo existe,2\n");
        $this->patchJson("/api/imports/{$import->id}", ['scale' => 5])->assertOk();

        $this->getJson("/api/imports/{$import->id}/rows?status=found,discarded")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJson(['data' => [[
                'row' => 1, 'title' => "Le Fabuleux Destin d'Amelie Poulain", 'category' => 'peliculas', 'rating' => 3.5,
                'saved_rating' => 70, 'status' => 'found', 'item_id' => $item->id,
                'match' => ['name' => 'Amélie', 'year' => 2001, 'thumb' => 'items/amelie-thumb.webp'],
            ]]]);
        $this->getJson("/api/imports/{$import->id}/rows?status=not_found")->assertJsonPath('data.0.match', null);
        $this->getJson("/api/imports/{$import->id}/rows?status=found,otro")->assertUnprocessable();
    }

    public function test_las_filas_se_filtran_por_categoria_y_por_los_dos_titulos(): void
    {
        $this->item('Amélie', ['original_title' => 'Le Fabuleux Destin']);
        $this->createItem($this->categories['series'], ['name' => 'Dark']);
        $import = $this->readyImport("Le Fabuleux Destin,9\nDark,8\n");
        $rows = fn (string $filters) => $this->getJson("/api/imports/{$import->id}/rows?status=found&{$filters}")->assertOk()->json('data.*.row');

        $this->assertSame([1, 2], $rows('category=&search='));
        $this->assertSame([2], $rows('category=series'));
        $this->assertSame([1], $rows('search=amelie'));
        $this->assertSame([1], $rows('search=fabuleux'));
        $this->assertSame([], $rows('category=series&search=amelie'));

        // Sin search_text, como las filas anteriores a la columna.
        $import->rows()->update(['search_text' => null]);
        $this->assertSame([1], $rows('search=fabuleux'));
    }

    public function test_lo_desmarcado_no_se_importa_ni_crea_titulos_ni_cuenta_para_el_maximo(): void
    {
        config(['kudos.imports.max_new_items' => 1]);
        $this->fakeSources(find: [
            'tt0000001' => ['movie_results' => [$this->movie(1, 'Uno', 'One', 1999)]],
            'tt0000002' => ['movie_results' => [$this->movie(2, 'Dos', 'Two', 1999)]],
        ]);
        $import = $this->uploadedImport("Const,Your Rating,Title,Title Type\ntt0000001,9,One,Movie\ntt0000002,8,Two,Movie\n");

        $this->patchJson("/api/imports/{$import->id}", ['selection' => ['selected' => false, 'rows' => [1]]])
            ->assertOk()
            ->assertJsonPath('data.new_items', 1)
            ->assertJson(['data' => ['counts' => ['found' => 1, 'discarded' => 1]]]);
        $this->assertSame(['discarded', 'found'], $this->getJson("/api/imports/{$import->id}/rows?status=found,discarded")->json('data.*.status'));

        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();

        $this->getJson("/api/imports/{$import->id}")
            ->assertJson(['data' => ['status' => 'completed', 'counts' => ['imported' => 1, 'discarded' => 1, 'not_imported' => 0]]]);
        $this->assertSame(['Dos'], Item::query()->pluck('name')->all());
        $this->assertSame([80], Vote::query()->pluck('rating')->all());
    }

    public function test_marcar_y_desmarcar_todas_respeta_los_filtros_y_solo_toca_las_encontradas(): void
    {
        $this->item('Alien');
        $this->item('Matrix');
        $this->createItem($this->categories['series'], ['name' => 'Dark']);
        $import = $this->readyImport("Alien,9\nMatrix,8\nDark,7\nNo existe,6\n");
        $select = function (array $selection) use ($import) {
            $this->patchJson("/api/imports/{$import->id}", ['selection' => $selection])->assertOk();

            return $import->rows()->orderBy('position')->pluck('status')->all();
        };

        $this->assertSame(['discarded', 'discarded', 'discarded', 'not_found'], $select(['selected' => false]));
        $this->assertSame(['found', 'found', 'discarded', 'not_found'], $select(['selected' => true, 'category' => 'peliculas']));
        $this->assertSame(['found', 'discarded', 'discarded', 'not_found'], $select(['selected' => false, 'search' => 'matrix']));
        $this->assertSame(['found', 'discarded', 'discarded', 'not_found'], $select(['selected' => true, 'rows' => [4]]));

        // Una lista vacía no significa «todas».
        $this->patchJson("/api/imports/{$import->id}", ['selection' => ['selected' => false, 'rows' => []]])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['selection' => []])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['selection' => ['rows' => [1]]])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['selection' => ['selected' => false, 'rows' => [99999999]]])->assertUnprocessable();
    }

    public function test_la_escala_solo_se_cambia_en_un_archivo_generico_y_si_caben_sus_notas(): void
    {
        $this->item('Matrix');
        $import = $this->readyImport("Matrix,8\n");
        $this->assertSame(10, $import->scale);

        $this->patchJson("/api/imports/{$import->id}", ['scale' => 5])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['scale' => 20])->assertUnprocessable();
        $this->patchJson("/api/imports/{$import->id}", ['scale' => 100])->assertOk()->assertJsonPath('data.scale', 100);
        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();
        $this->assertSame(8, Vote::query()->sole()->rating);
        $this->patchJson("/api/imports/{$import->id}", ['scale' => 10])->assertConflict();

        $id = $this->upload($this->voteFixture('letterboxd-ratings.csv'))->json('data.id');
        $this->patchJson("/api/imports/{$id}", ['scale' => 10])->assertUnprocessable();
    }

    public function test_nunca_cambia_un_voto_y_pasa_a_valorado_lo_que_no_lo_estaba(): void
    {
        $items = collect(['Matrix' => Vote::TYPE_VOTE, 'Hades' => Vote::TYPE_WANT, 'Celeste' => Vote::TYPE_NOT_INTERESTED, 'Portal' => null])
            ->map(function (?string $type, string $name) {
                $item = $this->item($name);

                if ($type !== null) {
                    Vote::factory()->create(['user_id' => $this->user->id, 'item_id' => $item->id, 'type' => $type, 'rating' => $type === Vote::TYPE_VOTE ? 20 : null]);
                }

                return $item->id;
            });
        $import = $this->readyImport("Matrix,9\nHades,8\nCeleste,7\nPortal,6\nPortal,1\n");
        $this->assertSame(1, $import->counts()['already_rated']);

        // Valorado entre la búsqueda y la confirmación: tampoco se toca.
        Vote::factory()->create(['user_id' => $this->user->id, 'item_id' => $items['Portal'], 'type' => Vote::TYPE_VOTE, 'rating' => 55]);
        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();

        $votes = Vote::query()->get()->keyBy('item_id');
        $this->assertSame([20, 80, 70, 55], $items->map(fn (string $id) => $votes[$id]->rating)->values()->all());
        $this->assertSame([false, true, true, false], $items->map(fn (string $id) => $votes[$id]->imported_at !== null)->values()->all());
        $this->assertSame([Vote::TYPE_VOTE], $votes->pluck('type')->unique()->values()->all());
    }

    public function test_no_da_kudos_por_voto_ni_racha_y_solo_la_primera_importacion_tiene_recompensa(): void
    {
        $this->item('Matrix');
        $this->item('Alien');
        $before = $this->user->profile->fresh()->getAttributes();

        $this->postJson("/api/imports/{$this->readyImport("Matrix,9\n")->id}/confirm")->assertOk();

        $this->assertSame(1, Vote::query()->count());
        $this->assertSame(['first_import_completed' => 200], KudosTransaction::query()->pluck('kudos_amount', 'reason')->all());
        $this->assertSame($before, $this->user->profile->fresh()->getAttributes());

        // Como quien importó antes de que hubiera recompensa: la segunda no la da.
        KudosTransaction::query()->delete();
        $this->postJson("/api/imports/{$this->readyImport("Alien,8\n")->id}/confirm")->assertOk();
        $this->assertSame(2, Vote::query()->count());
        $this->assertDatabaseCount('kudos_transactions', 0);
    }

    public function test_recalcula_las_medias_una_vez_al_final_y_confirmar_dos_veces_no_duplica_nada(): void
    {
        $items = [$this->item('Matrix'), $this->item('Hades')];
        $import = $this->readyImport("Matrix,9\nHades,8\n");
        Queue::fake([RecalculateItemStatsJob::class, ImportVotesJob::class]);

        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk()->assertJsonPath('data.status', 'importing');
        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();
        $this->deleteJson("/api/imports/{$import->id}")->assertConflict();
        Queue::assertPushed(ImportVotesJob::class, 1);

        // El job repetido, como si la cola lo entregara dos veces.
        $this->app->call([new ImportVotesJob($import->id), 'handle']);
        $this->app->call([new ImportVotesJob($import->id), 'handle']);

        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame(2, Vote::query()->count());
        Queue::assertPushed(RecalculateItemStatsJob::class, 1);
        Queue::assertPushed(RecalculateItemStatsJob::class, fn ($job) => collect($job->itemIds)->sort()->values()->all() === collect($items)->pluck('id')->sort()->values()->all());
    }

    public function test_una_busqueda_larga_sigue_en_otro_job_por_donde_iba(): void
    {
        Queue::fake([MatchVoteImportJob::class]);
        config(['catalog.providers.tmdb.rate_per_second' => 1]);
        $this->fakeSources();
        $rows = implode('', array_map(fn (int $n) => "tt{$n},9,Título {$n}\n", range(1000001, 1000040)));
        $import = $this->uploadedImport("Const,Your Rating,Title\n".$rows);

        $this->app->call([new MatchVoteImportJob($import->id), 'handle']);

        $pending = $import->counts()['pending'];
        $this->assertTrue($pending > 0 && $pending < 40);
        $this->assertSame('matching', $import->refresh()->status);
        Queue::assertPushed(MatchVoteImportJob::class, 2);

        $this->app->call([new MatchVoteImportJob($import->id), 'handle']);

        $this->assertSame(['ready', 40], [$import->refresh()->status, $import->counts()['not_found']]);
        Http::assertSentCount(40);
    }

    public function test_no_se_cancela_una_importacion_terminada(): void
    {
        $this->item('Matrix');
        $import = $this->readyImport("Matrix,9\n");
        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();

        $this->deleteJson("/api/imports/{$import->id}")->assertConflict();
        $this->assertSame('completed', $import->refresh()->status);
    }

    public function test_no_se_confirma_mientras_busca_ni_despues_de_cancelar(): void
    {
        Queue::fake([MatchVoteImportJob::class]);
        $id = $this->upload($this->csvFile("titulo,nota\nMatrix,9\n"))->assertJsonPath('data.status', 'matching')->json('data.id');

        $this->postJson("/api/imports/{$id}/confirm")->assertConflict();
        $this->deleteJson("/api/imports/{$id}")->assertOk();
        $this->postJson("/api/imports/{$id}/confirm")->assertConflict();
    }

    public function test_crea_como_mucho_los_titulos_permitidos_por_importacion(): void
    {
        config(['kudos.imports.max_new_items' => 1]);
        $this->fakeSources(find: [
            'tt0000001' => ['movie_results' => [$this->movie(1, 'Uno', 'One', 1999)]],
            'tt0000002' => ['movie_results' => [$this->movie(2, 'Dos', 'Two', 1999)]],
        ]);
        $id = $this->upload($this->csvFile("Const,Your Rating,Title,Title Type\ntt0000001,9,One,Movie\ntt0000002,8,Two,Movie\n"))->json('data.id');

        $this->postJson("/api/imports/{$id}/confirm")->assertOk();

        $this->getJson("/api/imports/{$id}")->assertJson(['data' => ['created_items' => 1, 'counts' => ['imported' => 1, 'not_imported' => 1]]]);
        $this->assertSame(['Uno'], Item::query()->pluck('name')->all());
    }

    public function test_una_busqueda_que_siempre_falla_no_impide_buscar_el_resto(): void
    {
        [$import, $job] = $this->searchWithFailingRow();
        $job->job->attempts = $job->tries;

        $this->app->call([$job, 'handle']);

        $this->assertSame(['not_found', 'pending'], $import->rows()->orderBy('position')->pluck('status')->all());
        Queue::assertPushed(MatchVoteImportJob::class, fn (MatchVoteImportJob $next) => $next->skippedInARow === 1);

        $this->app->call([new MatchVoteImportJob($import->id, skippedInARow: 1), 'handle']);
        Queue::assertPushed(MatchVoteImportJob::class, fn (MatchVoteImportJob $next) => $next->skippedInARow === 0 && $next->delay !== null);
        $this->app->call([new MatchVoteImportJob($import->id), 'handle']);

        $this->assertSame('ready', $import->refresh()->status);
        $this->assertSame([1, 1], [$import->counts()['found'], $import->counts()['not_found']]);
    }

    public function test_un_acierto_reinicia_la_cuenta_de_fallos_seguidos_tambien_tras_un_reintento(): void
    {
        // Con la cola de verdad: un reintento recupera los datos con los que se encoló el job.
        config(['queue.default' => 'database']);
        $found = fn (int $id) => ['movie_results' => [$this->movie($id, "Película {$id}", "Movie {$id}", 1999)]];
        $this->fakeSources(
            find: ['tt0000003' => $found(3), 'tt0000005' => $found(5)],
            failingPaths: ['/find/tt0000001', '/find/tt0000002', '/find/tt0000004'],
        );
        $rows = implode('', array_map(fn (int $n) => "tt000000{$n},9,Película {$n}\n", range(1, 5)));
        $import = $this->uploadedImport("Const,Your Rating,Title\n".$rows);

        for ($i = 0; $i < 30 && DB::table('jobs')->exists(); $i++) {
            $this->travel(601)->seconds();
            $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
        }

        $this->assertSame('ready', $import->refresh()->status);
        $this->assertSame([2, 3], [$import->counts()['found'], $import->counts()['not_found']]);
    }

    public function test_una_busqueda_que_falla_se_reintenta_y_con_varias_seguidas_se_da_la_fuente_por_caida(): void
    {
        [$import, $job] = $this->searchWithFailingRow();
        $this->assertThrows(fn () => $this->app->call([$job, 'handle']), RequestException::class);

        $job = (new MatchVoteImportJob($import->id, skippedInARow: 2))->withFakeQueueInteractions();
        $job->job->attempts = $job->tries;
        $this->assertThrows(fn () => $this->app->call([$job, 'handle']), RequestException::class);
        $this->assertSame(2, $import->rows()->where('status', VoteImportRow::STATUS_PENDING)->count());

        $job->failed(new RuntimeException('TMDB no responde'));
        $this->assertSame('failed', $import->refresh()->status);
    }

    public function test_un_titulo_que_siempre_falla_no_impide_importar_el_resto(): void
    {
        [$import, $job] = $this->importWithFailingTitle();
        $job->job->attempts = $job->tries;

        // El job siguiente, con la cola síncrona, se ejecuta aquí mismo.
        $this->app->call([$job, 'handle']);

        $this->assertSame('completed', $import->refresh()->status);
        $this->assertSame([1, 1], [$import->counts()['imported'], $import->counts()['not_imported']]);
        $this->assertSame(['Dos'], Item::query()->pluck('name')->all());
    }

    public function test_un_titulo_que_falla_se_reintenta_y_con_varios_seguidos_se_da_la_fuente_por_caida(): void
    {
        [$import, $job] = $this->importWithFailingTitle();
        $this->assertThrows(fn () => $this->app->call([$job, 'handle']), RequestException::class);

        $job = (new ImportVotesJob($import->id, skippedInARow: 2))->withFakeQueueInteractions();
        $job->job->attempts = $job->tries;
        $this->assertThrows(fn () => $this->app->call([$job, 'handle']), RequestException::class);

        $this->assertSame(2, $import->rows()->where('status', VoteImportRow::STATUS_FOUND)->count());
    }

    public function test_si_falla_a_medias_conserva_los_votos_guardados_y_recalcula_sus_medias(): void
    {
        Queue::fake([RecalculateItemStatsJob::class]);
        $item = $this->item('Dos');
        $item->sources()->create(['provider' => 'tmdb', 'external_id' => 'movie:2']);
        config(['kudos.badges.all_rounder.goal' => 1]);
        Category::where('slug', '!=', 'peliculas')->update(['is_active' => false]);
        [$import, $job] = $this->importWithFailingTitle();
        $this->assertThrows(fn () => $this->app->call([$job, 'handle']), RequestException::class);

        $job->failed(new RuntimeException('TMDB no responde'));

        $this->assertSame('failed', $import->refresh()->status);
        $this->assertSame([$item->id], $this->user->votes()->pluck('item_id')->all());
        $this->assertSame([UserBadge::ALL_ROUNDER], $this->user->badges()->pluck('badge')->all());
        Queue::assertPushed(RecalculateItemStatsJob::class, fn (RecalculateItemStatsJob $job) => $job->itemIds === [$item->id]);
    }

    public function test_si_la_fuente_sigue_fallando_la_importacion_termina_con_error_y_sin_filas(): void
    {
        $import = $this->readyImport("Matrix,9\n");
        $import->update(['status' => VoteImport::STATUS_IMPORTING]);
        $import->rows()->update(['status' => VoteImportRow::STATUS_FOUND]);

        (new ImportVotesJob($import->id))->failed(new RuntimeException('TMDB no responde'));

        $import->refresh();
        $this->assertSame(['failed', 1], [$import->status, $import->counts()['not_imported']]);
        $this->assertSame(0, VoteImportRow::query()->count());
    }

    public function test_las_importaciones_abandonadas_caducan_a_los_siete_dias(): void
    {
        $import = $this->readyImport("Matrix,9\n");
        $this->travel(6)->days();
        $this->artisan('imports:prune')->assertSuccessful();
        $this->assertSame('ready', $import->refresh()->status);

        $this->travel(2)->days();
        $this->artisan('imports:prune')->assertSuccessful();
        $this->assertSame('expired', $import->refresh()->status);
        $this->assertSame(1, $import->counts()['not_found']);
        $this->assertSame(0, VoteImportRow::query()->count());
    }

    public function test_una_importacion_antigua_recien_confirmada_no_caduca(): void
    {
        Queue::fake([ImportVotesJob::class]);
        $this->item('Matrix');
        $import = $this->readyImport("Matrix,9\n");
        $this->travel(8)->days();
        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();

        $this->artisan('imports:prune')->assertSuccessful();

        $this->assertSame('importing', $import->refresh()->status);
        $this->assertSame(1, $import->rows()->count());
    }

    public function test_el_resumen_entra_en_la_exportacion_y_se_borra_con_la_cuenta(): void
    {
        $this->item('Matrix');
        $this->postJson("/api/imports/{$this->readyImport("Matrix,9\n")->id}/confirm")->assertOk();

        $this->getJson('/api/profile/export')
            ->assertOk()
            ->assertJsonPath('data.vote_imports.0.source', 'generic')
            ->assertJsonPath('data.vote_imports.0.summary.imported', 1)
            ->assertJsonPath('data.votes.0.imported_at', now()->toIso8601String());

        $this->deleteJson('/api/profile', ['password' => 'password'])->assertSuccessful();
        $this->assertSame(0, VoteImport::query()->count());
    }
}

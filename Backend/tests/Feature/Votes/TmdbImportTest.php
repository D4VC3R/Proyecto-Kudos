<?php

namespace Tests\Feature\Votes;

use App\Jobs\Catalog\DownloadItemImagesJob;
use App\Jobs\MatchVoteImportJob;
use App\Jobs\ReadTmdbAccountJob;
use App\Jobs\RevokeTmdbAccessJob;
use App\Models\Item;
use App\Models\ItemSource;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Closure;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class TmdbImportTest extends TestCase
{
    use CreatesItems, FakesVoteImportSources, RefreshDatabase;

    private const ACCESS_TOKEN = 'permiso-secreto-de-la-cuenta';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://kudos.test', 'sanctum.stateful' => ['kudos.test']]);
        $this->withHeader('Referer', 'https://kudos.test/');
        $this->setUpSources();
        $this->user = $this->actingAsUser();
        Bus::fake([DownloadItemImagesJob::class]);
    }

    /**
     * @param  array<string, list<list<array<string, mixed>>>>  $lists  Páginas de cada lista de la cuenta
     * @param  array<string, Closure>  $responses  Otra respuesta para «MÉTODO ruta»
     */
    private function fakeTmdb(array $lists = [], array $responses = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($lists, $responses) {
            $path = substr((string) parse_url($request->url(), PHP_URL_PATH), 1);
            if (isset($responses["{$request->method()} {$path}"])) {
                return $responses["{$request->method()} {$path}"]($request);
            }

            if (str_starts_with($path, '4/account/cuenta-1/')) {
                $pages = $lists[substr($path, strlen('4/account/cuenta-1/'))] ?? [[]];

                return Http::response(['page' => $request['page'], 'results' => $pages[$request['page'] - 1], 'total_pages' => count($pages)]);
            }

            return match ("{$request->method()} {$path}") {
                'POST 4/auth/request_token' => Http::response(['success' => true, 'request_token' => 'peticion-1']),
                'POST 4/auth/access_token' => Http::response(['success' => true, 'access_token' => self::ACCESS_TOKEN, 'account_id' => 'cuenta-1']),
                'DELETE 4/auth/access_token' => Http::response(['success' => true]),
                'GET 3/genre/movie/list', 'GET 3/genre/tv/list' => Http::response(['genres' => []]),
                'GET 3/movie/603' => Http::response($this->movie(603, 'Matrix', 'The Matrix', 1999)),
                default => null,
            };
        });
    }

    /** @return array<string, mixed> */
    private function rated(array $result, float $rating): array
    {
        return $result + ['account_rating' => ['value' => $rating, 'created_at' => '2024-01-01T00:00:00.000Z']];
    }

    private function linkedItem(string $externalId, string $name, string $category = 'peliculas'): Item
    {
        return tap(
            $this->createItem($this->categories[$category], ['name' => $name]),
            fn (Item $item) => ItemSource::create(['item_id' => $item->id, 'provider' => 'tmdb', 'external_id' => $externalId, 'is_primary' => true]),
        );
    }

    private function connect(): VoteImport
    {
        $this->postJson('/api/imports/tmdb')->assertOk();

        return VoteImport::query()->findOrFail($this->postJson('/api/imports/tmdb/complete')->assertCreated()->json('data.id'));
    }

    private function assertRevoked(int $times = 1): void
    {
        $this->assertCount($times, Http::recorded(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.themoviedb.org/4/auth/access_token'
            && $request['access_token'] === self::ACCESS_TOKEN
            && $request->hasHeader('Authorization', 'Bearer token-de-prueba')));
    }

    private function readJob(VoteImport $import): ReadTmdbAccountJob
    {
        return new ReadTmdbAccountJob($import->id, 'cuenta-1', self::ACCESS_TOKEN);
    }

    private function emptyImport(): VoteImport
    {
        return VoteImport::create([
            'user_id' => $this->user->id, 'source' => VoteImport::SOURCE_TMDB, 'scale' => 10, 'max_rating' => 10,
            'summary' => ['total' => 0, 'episodes' => 0, 'invalid' => 0],
        ]);
    }

    public function test_importa_las_notas_y_los_pendientes_y_retira_el_permiso(): void
    {
        $dark = $this->linkedItem('tv:70523', 'Dark', 'series');
        $alien = $this->linkedItem('movie:348', 'Alien');
        $this->fakeTmdb([
            'movie/rated' => [[$this->rated($this->movie(603, 'Matrix', 'The Matrix', 1999), 8.5)]],
            'tv/rated' => [[$this->rated($this->show(70523, 'Dark', 'Dark', 2017), 9)]],
            // Matrix está también valorada: cuenta la nota.
            'movie/watchlist' => [[$this->movie(603, 'Matrix', 'The Matrix', 1999), $this->movie(348, 'Alien', 'Alien', 1979)]],
        ]);

        $this->postJson('/api/imports/tmdb')
            ->assertOk()
            ->assertJsonPath('data.approval_url', 'https://www.themoviedb.org/auth/access?request_token=peticion-1');
        Http::assertSent(fn (Request $request) => $request['redirect_to'] === 'https://kudos.test/importar/tmdb');

        $id = $this->postJson('/api/imports/tmdb/complete')
            ->assertCreated()
            ->assertJsonPath('data.source', 'tmdb')
            ->assertJsonPath('data.can_change_scale', false)
            ->json('data.id');

        $this->getJson("/api/imports/{$id}")
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.new_items', 1)
            ->assertJson(['data' => ['counts' => ['total' => 3, 'found' => 3, 'doubtful' => 0]]]);
        $this->getJson("/api/imports/{$id}/rows?status=found")->assertJson(['data' => [
            ['saved_rating' => 85, 'match' => ['name' => 'Matrix', 'year' => 1999, 'thumb' => 'https://image.tmdb.org/t/p/w185/poster.jpg']],
            ['saved_rating' => 90, 'match' => ['name' => 'Dark']],
            ['saved_rating' => null, 'match' => ['name' => 'Alien']],
        ]]);
        $this->assertSame(0, Vote::query()->count());
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/4/account/') && $request->hasHeader('Authorization', 'Bearer '.self::ACCESS_TOKEN));
        $this->assertRevoked();

        $this->postJson("/api/imports/{$id}/confirm")->assertOk();

        $votes = Vote::query()->with('item')->get()->keyBy('item.name')->map(fn (Vote $vote) => [$vote->type, $vote->rating]);
        $this->assertEquals(['Matrix' => ['vote', 85], 'Dark' => ['vote', 90], 'Alien' => ['want', null]], $votes->all());
        $this->assertSame([1, 0], [$dark->refresh()->vote_count, $alien->refresh()->vote_count]);
    }

    public function test_un_pendiente_nunca_cambia_un_voto(): void
    {
        $votes = ['Matrix' => Vote::factory()->rated(20), 'Alien' => Vote::factory()->want(), 'Tron' => Vote::factory()->notInterested(), 'Dune' => null];
        $watchlist = [];

        foreach (array_keys($votes) as $i => $name) {
            $item = $this->linkedItem('movie:'.($i + 1), $name);
            $watchlist[] = $this->movie($i + 1, $name, $name, 2000);
            $votes[$name]?->byUser($this->user)->forItem($item)->create();
        }

        $this->fakeTmdb(['movie/watchlist' => [$watchlist]]);
        $import = $this->connect();
        $this->assertSame([3, 1], [$import->counts()['already_rated'], $import->counts()['found']]);

        // Descartado entre la búsqueda y la confirmación: tampoco se toca.
        Vote::factory()->byUser($this->user)->forItem($item)->notInterested()->create();
        $this->postJson("/api/imports/{$import->id}/confirm")->assertOk();

        $this->assertSame(0, Vote::query()->whereNotNull('imported_at')->count());
        $this->assertEquals(
            ['Matrix' => 'vote', 'Alien' => 'want', 'Tron' => 'not_interested', 'Dune' => 'not_interested'],
            Vote::query()->with('item')->get()->pluck('type', 'item.name')->all(),
        );
    }

    public function test_un_titulo_retirado_o_para_adultos_no_se_importa(): void
    {
        $this->linkedItem('movie:1', 'Retirada')->delete();
        $this->fakeTmdb(['movie/rated' => [[
            $this->rated($this->movie(1, 'Retirada', 'Retirada', 2000), 8),
            $this->rated(['adult' => true] + $this->movie(2, 'Adultos', 'Adultos', 2000), 8),
        ]]]);

        $this->assertSame(2, $this->connect()->counts()['not_found']);
    }

    public function test_sin_haberla_empezado_en_su_sesion_no_importa_nada(): void
    {
        $this->fakeTmdb();
        $this->postJson('/api/imports/tmdb/complete')->assertUnprocessable()->assertJsonPath('error.code', 'tmdb_not_requested');

        $this->postJson('/api/imports/tmdb')->assertOk();
        $this->actingAsUser();
        $this->postJson('/api/imports/tmdb/complete', ['request_token' => 'peticion-1'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'tmdb_not_requested');

        $this->assertSame(0, VoteImport::query()->count());
        Http::assertSentCount(1);
    }

    public function test_a_los_quince_minutos_la_peticion_ha_caducado(): void
    {
        $this->fakeTmdb();
        $this->postJson('/api/imports/tmdb')->assertOk();
        $this->travel(15)->minutes();

        $this->postJson('/api/imports/tmdb/complete')->assertUnprocessable()->assertJsonPath('error.code', 'tmdb_expired');

        $this->assertSame(0, VoteImport::query()->count());
        Http::assertSentCount(1);
    }

    public function test_si_no_da_permiso_no_importa_nada(): void
    {
        $this->fakeTmdb(responses: ['POST 4/auth/access_token' => fn () => Http::response(['status_code' => 41], 422)]);
        $this->postJson('/api/imports/tmdb')->assertOk();

        $this->postJson('/api/imports/tmdb/complete')->assertUnprocessable()->assertJsonPath('error.code', 'tmdb_not_approved');
        // El request token es de un solo uso.
        $this->postJson('/api/imports/tmdb/complete')->assertUnprocessable()->assertJsonPath('error.code', 'tmdb_not_requested');

        $this->assertSame(0, VoteImport::query()->count());
    }

    public function test_si_tmdb_no_responde_al_volver_se_puede_reintentar(): void
    {
        $this->fakeTmdb(responses: ['POST 4/auth/request_token' => fn () => Http::response(null, 503)]);
        $this->postJson('/api/imports/tmdb')->assertServiceUnavailable()->assertJsonPath('error.code', 'catalog_unavailable');

        $this->fakeTmdb();
        $this->postJson('/api/imports/tmdb')->assertOk();
        $this->fakeTmdb(responses: ['POST 4/auth/access_token' => fn () => Http::response(null, 429)]);
        $this->postJson('/api/imports/tmdb/complete')->assertServiceUnavailable();

        $this->fakeTmdb();
        $this->postJson('/api/imports/tmdb/complete')->assertCreated();
    }

    public function test_con_otra_importacion_en_curso_no_empieza_y_retira_el_permiso_que_ya_tuviera(): void
    {
        $this->fakeTmdb(responses: ['POST 4/auth/access_token' => function () {
            // Otra pestaña empieza una importación mientras TMDB responde.
            $this->emptyImport();

            return Http::response(['access_token' => self::ACCESS_TOKEN, 'account_id' => 'cuenta-1']);
        }]);
        $this->postJson('/api/imports/tmdb')->assertOk();

        $this->postJson('/api/imports/tmdb/complete')->assertConflict();
        $this->assertRevoked();

        $this->postJson('/api/imports/tmdb')->assertConflict();
        $this->assertSame(1, VoteImport::query()->count());
    }

    public function test_cuenta_para_el_limite_diario_y_avisa_antes_de_ir_a_tmdb(): void
    {
        config(['kudos.imports.per_day' => 1]);
        $this->fakeTmdb();
        $this->deleteJson("/api/imports/{$this->connect()->id}")->assertOk();

        $this->postJson('/api/imports/tmdb')->assertTooManyRequests();
    }

    public function test_lee_todas_las_paginas_por_tramos_hasta_el_maximo_de_filas(): void
    {
        config(['kudos.imports.max_rows' => 50, 'catalog.providers.tmdb.rate_per_second' => 1]);
        Queue::fake([ReadTmdbAccountJob::class, MatchVoteImportJob::class]);
        $pages = array_map(fn (int $page) => [$this->rated($this->movie($page, "Título {$page}", "Título {$page}", 2000), 7)], range(1, 60));
        // La lista ha cambiado mientras se leía y un título se repite en dos páginas.
        $pages[1] = $pages[0];
        $this->fakeTmdb(['movie/rated' => $pages]);
        $import = $this->emptyImport();

        $this->app->call([$this->readJob($import), 'handle']);

        $read = $import->rows()->count();
        $this->assertTrue($read > 0 && $read < 50);
        $this->assertRevoked(0);
        Queue::assertPushed(MatchVoteImportJob::class, 0);

        // El tramo siguiente falla después de guardar una fila: el reintento no la duplica.
        $next = Queue::pushed(ReadTmdbAccountJob::class)->sole();
        VoteImportRow::query()->create(['vote_import_id' => $import->id, 'position' => $read + 1, 'title' => 'A medias', 'external_id' => 'movie:'.($read + 2)]);
        $this->app->call([$next, 'handle']);

        $this->assertSame(range(1, 50), $import->rows()->orderBy('position')->pluck('position')->all());
        $this->assertSame(['movie:1', 'movie:3', 'movie:4'], $import->rows()->orderBy('position')->limit(3)->pluck('external_id')->all());
        $this->assertSame(50, $import->rows()->distinct()->count('external_id'));
        $this->assertSame(50, $import->refresh()->counts()['total']);
        $this->assertRevoked();
        Queue::assertPushed(MatchVoteImportJob::class, 1);
    }

    public function test_un_429_se_reintenta_y_si_sigue_falla_la_importacion_y_retira_el_permiso(): void
    {
        Queue::fake([MatchVoteImportJob::class]);
        $attempts = 0;
        $this->fakeTmdb(responses: ['GET 4/account/cuenta-1/movie/rated' => function () use (&$attempts) {
            return ++$attempts === 1 ? Http::response(null, 429) : Http::response(['results' => [], 'total_pages' => 1]);
        }]);
        $import = $this->emptyImport();
        $this->app->call([$this->readJob($import), 'handle']);
        $this->assertSame(2, $attempts);
        $this->assertRevoked();

        $this->fakeTmdb(responses: ['GET 4/account/cuenta-1/movie/rated' => fn () => Http::response(null, 429)]);
        $job = $this->readJob($import);
        $this->assertThrows(fn () => $this->app->call([$job, 'handle']), RequestException::class);
        $this->assertSame('matching', $import->refresh()->status);
        $job->failed(null);

        $this->assertSame('failed', $import->refresh()->status);
        $this->assertRevoked();
    }

    public function test_cancelar_mientras_lee_retira_el_permiso_sin_dejar_filas(): void
    {
        $import = $this->emptyImport();
        $this->fakeTmdb(responses: ['GET 4/account/cuenta-1/movie/rated' => function () use ($import) {
            $this->deleteJson("/api/imports/{$import->id}")->assertOk();

            return Http::response(['results' => [$this->rated($this->movie(603, 'Matrix', 'The Matrix', 1999), 8)], 'total_pages' => 5]);
        }]);

        $this->app->call([$this->readJob($import), 'handle']);

        $this->assertSame(['cancelled', 0], [$import->refresh()->status, $import->rows()->count()]);
        $this->assertRevoked();
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'GET'));
    }

    public function test_retirar_el_permiso_se_reintenta_salvo_si_ya_no_existe(): void
    {
        foreach ([401, 503] as $status) {
            $this->fakeTmdb(responses: ['DELETE 4/auth/access_token' => fn () => Http::response(null, $status)]);
            $this->assertThrows(fn () => $this->app->call([new RevokeTmdbAccessJob(self::ACCESS_TOKEN), 'handle']), RequestException::class);
        }

        $this->fakeTmdb(responses: ['DELETE 4/auth/access_token' => fn () => Http::response(['status_code' => 37], 404)]);
        $this->app->call([new RevokeTmdbAccessJob(self::ACCESS_TOKEN), 'handle']);
        $this->assertRevoked();
    }

    public function test_el_permiso_solo_existe_cifrado_en_la_cola_y_no_sale_en_los_logs(): void
    {
        config(['queue.default' => 'database']);
        $logs = [];
        Log::listen(function ($log) use (&$logs) {
            $logs[] = $log->message.json_encode($log->context).($log->context['exception'] ?? '');
        });
        $this->fakeTmdb(responses: ['GET 4/account/cuenta-1/movie/rated' => fn () => Http::response(null, 503)]);
        $import = $this->connect();

        $payload = DB::table('jobs')->sole()->payload;
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, $payload);
        $this->assertStringContainsString(self::ACCESS_TOKEN, $this->app->make(Encrypter::class)->decrypt(json_decode($payload, true)['data']['command']));
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, json_encode([$import->getAttributes(), session()->all()]));

        // Agota los intentos de la lectura y después ejecuta la retirada del permiso.
        foreach (range(1, 6) as $i) {
            $this->artisan('queue:work', ['--once' => true]);
            $this->travel(11)->minutes();
        }

        $this->assertSame('failed', $import->refresh()->status);
        $this->assertRevoked();
        $failed = DB::table('failed_jobs')->sole();
        $this->assertNotEmpty($logs);
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, $failed->payload.$failed->exception.implode($logs));
    }
}

<?php

namespace Tests\Feature\Catalog;

use App\Catalog\CatalogProviderRegistry;
use App\Jobs\Catalog\FetchNewCatalogItemsJob;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Category;
use App\Models\ItemSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * El límite de FetchNewCatalogItemsJob cuenta solo los ítems nuevos de la categoría: los que ya existen se descartan.
 */
class FetchNewCatalogItemsJobTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private Category $peliculas;

    private Category $series;

    private Category $videojuegos;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'catalog.user_agent' => 'KudosTest/1.0 (+https://kudos.test)',
            'catalog.providers.tmdb.token' => 'token-de-prueba',
            'catalog.providers.igdb.client_id' => 'id-de-prueba',
            'catalog.providers.igdb.client_secret' => 'secreto-de-prueba',
        ]);
        // Tiempo congelado y sincronizado con las esperas: el límite de IGDB avanza el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Cache::flush();
        Queue::fake([ImportCatalogItemJob::class]);

        $this->peliculas = $this->createCategory('peliculas', 'Películas');
        $this->series = $this->createCategory('series', 'Series');
        $this->videojuegos = $this->createCategory('videojuegos', 'Videojuegos');
    }

    private function runJob(string $slug, int $limit): void
    {
        (new FetchNewCatalogItemsJob($slug, $limit))->handle(app(CatalogProviderRegistry::class));
    }

    /** Crea un ítem de la categoría con su fuente primaria (borrado si $trashed). */
    private function importedSource(Category $category, string $provider, string $externalId, bool $trashed = false): void
    {
        $item = $this->createItem($category);

        ItemSource::create([
            'item_id' => $item->id,
            'provider' => $provider,
            'external_id' => $externalId,
            'url' => null,
            'is_primary' => true,
            'last_synced_at' => now(),
        ]);

        if ($trashed) {
            $item->delete();
        }
    }

    /** @return list<string> */
    private function queuedIds(): array
    {
        return Queue::pushed(ImportCatalogItemJob::class)
            ->map(fn ($job) => $job->externalId)
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function movieIds(int ...$ids): array
    {
        return array_map(fn (int $id) => "movie:{$id}", $ids);
    }

    /** @param  list<int>  $ids */
    private function listPage(array $ids, int $page = 1, int $totalPages = 1): array
    {
        return [
            'page' => $page,
            'total_pages' => $totalPages,
            'total_results' => count($ids),
            'results' => array_map(fn (int $id) => ['id' => $id, 'title' => "Título {$id}", 'genre_ids' => [], 'popularity' => 1.0], $ids),
        ];
    }

    /** movie/popular pagina 20 ids por página ($page*100+1 … $page*100+20); now_playing y upcoming van vacíos. */
    private function fakePopularMovies(int $totalPages): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/popular*' => function (Request $request) use ($totalPages) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $page = (int) $query['page'];

                return Http::response($this->listPage(range($page * 100 + 1, $page * 100 + 20), $page, $totalPages));
            },
            'api.themoviedb.org/3/movie/now_playing*' => Http::response($this->listPage([])),
            'api.themoviedb.org/3/movie/upcoming*' => Http::response($this->listPage([])),
        ]);
    }

    private function fakeSinglePage(array $ids): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/popular*' => Http::response($this->listPage($ids)),
            'api.themoviedb.org/3/movie/now_playing*' => Http::response($this->listPage([])),
            'api.themoviedb.org/3/movie/upcoming*' => Http::response($this->listPage([])),
        ]);
    }

    public function test_con_la_primera_pagina_importada_encola_limit_nuevos_de_las_siguientes(): void
    {
        $this->fakePopularMovies(5);

        foreach (range(101, 120) as $id) {
            $this->importedSource($this->peliculas, 'tmdb', "movie:{$id}");
        }

        $this->runJob('peliculas', 25);

        $this->assertSame(
            $this->movieIds(...range(201, 220), ...range(301, 305)),
            $this->queuedIds()
        );
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'movie/popular')
            && str_contains($request->url(), 'page=4'));
    }

    public function test_para_en_max_pages_si_no_reune_limit_nuevos(): void
    {
        $requests = 0;
        $maxOffset = 0;

        Http::fake([
            'id.twitch.tv/oauth2/token*' => Http::response(['access_token' => 'token-igdb-de-prueba', 'expires_in' => 5000000, 'token_type' => 'bearer']),
            'api.igdb.com/v4/games' => function (Request $request) use (&$requests, &$maxOffset) {
                $requests++;
                preg_match('/offset (\d+);/', $request->body(), $matches);
                $offset = (int) $matches[1];
                $maxOffset = max($maxOffset, $offset);

                return Http::response(array_map(
                    fn (int $i) => ['id' => $offset + $i, 'name' => "Juego {$i} del offset {$offset}"],
                    range(1, 50)
                ));
            },
        ]);

        foreach (range(1, 50) as $id) {
            $this->importedSource($this->videojuegos, 'igdb', (string) $id);
        }

        $this->runJob('videojuegos', 5000);

        $queued = $this->queuedIds();
        $this->assertCount(950, $queued);
        $this->assertSame([], array_intersect($queued, array_map('strval', range(1, 50))));
        $this->assertSame(40, $requests);
        $this->assertLessThan(1000, $maxOffset);
    }

    public function test_un_item_borrado_cuenta_como_existente(): void
    {
        $this->fakeSinglePage([101, 102]);
        $this->importedSource($this->peliculas, 'tmdb', 'movie:101', trashed: true);

        $this->runJob('peliculas', 5);

        $this->assertSame(['movie:102'], $this->queuedIds());
    }

    public function test_una_fuente_de_otra_categoria_no_cuenta(): void
    {
        $this->fakeSinglePage([101, 102]);
        $this->importedSource($this->series, 'tmdb', 'movie:101');

        $this->runJob('peliculas', 5);

        $this->assertEqualsCanonicalizing(['movie:101', 'movie:102'], $this->queuedIds());
    }

    public function test_comprueba_los_existentes_por_bloques_y_no_por_item(): void
    {
        $this->fakePopularMovies(3);
        $queries = 0;

        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'item_sources')) {
                $queries++;
            }
        });

        $this->runJob('peliculas', 100);

        $this->assertCount(60, $this->queuedIds());
        $this->assertSame(2, $queries);
    }

    public function test_descarta_los_resultados_sin_id_o_sin_titulo_sin_pedir_su_ficha(): void
    {
        $valid = $this->listPage([101])['results'][0];

        Http::fake([
            'api.themoviedb.org/3/movie/popular*' => Http::response([
                ...$this->listPage([]),
                'results' => [['title' => 'Sin id'], [...$valid, 'id' => 0], [...$valid, 'id' => 102, 'title' => ' '], 'texto', $valid],
            ]),
            'api.themoviedb.org/3/movie/*' => Http::response($this->listPage([])),
        ]);

        $this->runJob('peliculas', 5);

        $this->assertSame(['movie:101'], $this->queuedIds());
        Http::assertSentCount(3); // solo los tres listados
    }

    public function test_limite_cero_no_pide_nada(): void
    {
        Http::fake();

        $this->runJob('peliculas', 0);

        $this->assertSame([], $this->queuedIds());
        Http::assertNothingSent();
    }

    public function test_sin_nuevos_no_encola_nada(): void
    {
        $this->fakeSinglePage([101, 102, 103]);

        foreach ([101, 102, 103] as $id) {
            $this->importedSource($this->peliculas, 'tmdb', "movie:{$id}");
        }

        $this->runJob('peliculas', 5);

        Queue::assertNotPushed(ImportCatalogItemJob::class);
    }
}

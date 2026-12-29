<?php

namespace Tests\Feature\Votes;

use App\Models\Item;
use App\Models\VoteImportRow;
use App\Services\Votes\VoteImportMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class VoteImportMatcherTest extends TestCase
{
    use CreatesItems, FakesVoteImportSources, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSources();
    }

    /** @return array<string, mixed> */
    private function match(array $row, array $ratedItemIds = []): array
    {
        return app(VoteImportMatcher::class)->match(new VoteImportRow($row), $ratedItemIds);
    }

    private function linkedItem(string $externalId, array $attrs): Item
    {
        $item = $this->createItem($this->categories['peliculas'], $attrs);
        $item->sources()->create(['provider' => 'tmdb', 'external_id' => $externalId]);

        return $item;
    }

    public function test_con_id_de_imdb_usa_find_de_tmdb(): void
    {
        $this->fakeSources(find: ['tt0944947' => ['tv_results' => [$this->show(1399, 'Juego de tronos', 'Game of Thrones', 2011)]]]);

        $this->assertSame(
            [
                'status' => 'found', 'category' => 'series', 'item_id' => null, 'external_id' => 'tv:1399',
                'match' => ['name' => 'Juego de tronos', 'year' => 2011, 'thumb' => 'https://image.tmdb.org/t/p/w185/poster.jpg'],
            ],
            $this->match(['title' => 'Game of Thrones', 'imdb_id' => 'tt0944947'])
        );
        $this->assertSame(['status' => 'not_found'], $this->match(['title' => 'Otra', 'imdb_id' => 'tt0000001']));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/search/'));
    }

    public function test_un_titulo_que_ya_esta_en_kudos_se_reconoce_y_se_distingue_si_esta_valorado(): void
    {
        $item = $this->linkedItem('movie:603', ['name' => 'Matrix']);
        $this->fakeSources(find: ['tt0133093' => ['movie_results' => [$this->movie(603, 'Matrix', 'The Matrix', 1999)]]]);
        $row = ['title' => 'The Matrix', 'imdb_id' => 'tt0133093'];

        $this->assertSame(['found', $item->id], array_values(array_intersect_key($this->match($row), ['status' => 1, 'item_id' => 1])));
        $this->assertSame('already_rated', $this->match($row, [$item->id => true])['status']);

        // Retirado de Kudos: ni se vota ni se vuelve a crear.
        $item->update(['status' => Item::STATUS_INACTIVE]);
        $this->assertSame('not_found', $this->match($row)['status']);
    }

    public function test_busca_primero_en_el_catalogo_sin_tildes_ni_mayusculas(): void
    {
        $this->fakeSources();
        $item = $this->createItem($this->categories['peliculas'], ['name' => 'Amélie', 'released_at' => '2001-04-25']);

        $match = $this->match(['title' => 'AMELIE', 'year' => 2001, 'category' => 'peliculas']);

        $this->assertSame(['found', $item->id], [$match['status'], $match['item_id']]);
        Http::assertNothingSent();
    }

    public function test_busca_en_la_fuente_con_un_ano_de_margen(): void
    {
        $this->fakeSources(movies: [$this->movie(603, 'Matrix', 'The Matrix', 1999)]);

        $this->assertSame('movie:603', $this->match(['title' => 'The Matrix', 'year' => 2000, 'category' => 'peliculas'])['external_id']);
        $this->assertSame('not_found', $this->match(['title' => 'The Matrix', 'year' => 2001, 'category' => 'peliculas'])['status']);
    }

    public function test_reconoce_el_titulo_en_ingles_de_una_pelicula_de_otro_idioma(): void
    {
        $this->fakeSources(
            movies: [$this->movie(146, 'Tigre y dragón', '臥虎藏龍', 2000)],
            englishMovies: [$this->movie(146, 'Crouching Tiger, Hidden Dragon', '臥虎藏龍', 2000)],
        );

        $this->assertSame('movie:146', $this->match(['title' => 'Crouching Tiger, Hidden Dragon', 'year' => 2000, 'category' => 'peliculas'])['external_id']);
    }

    public function test_el_titulo_en_ingles_vale_tambien_si_la_pelicula_ya_esta_en_kudos(): void
    {
        $item = $this->linkedItem('movie:670', ['name' => 'Old Boy', 'released_at' => '2003-11-21']);
        $this->fakeSources(
            movies: [$this->movie(670, 'Old Boy', '올드보이', 2003)],
            englishMovies: [$this->movie(670, 'Oldboy', '올드보이', 2003)],
        );

        $match = $this->match(['title' => 'Oldboy', 'year' => 2003, 'category' => 'peliculas']);

        $this->assertSame(['found', $item->id], [$match['status'], $match['item_id'] ?? null]);
    }

    public function test_con_varias_igual_de_buenas_es_dudosa_con_un_maximo_de_cinco(): void
    {
        $this->fakeSources(movies: array_map(fn (int $id) => $this->movie($id, 'Drácula', 'Dracula', 1950 + $id), range(1, 7)));

        $match = $this->match(['title' => 'Dracula', 'category' => 'peliculas']);

        $this->assertSame('doubtful', $match['status']);
        $this->assertCount(5, $match['candidates']);
        $this->assertSame([
            'category' => 'peliculas', 'external_id' => 'movie:1', 'item_id' => null, 'name' => 'Drácula', 'year' => 1951,
            'thumb' => 'https://image.tmdb.org/t/p/w185/poster.jpg',
        ], $match['candidates'][0]);
    }

    public function test_un_titulo_solo_parecido_o_sin_ano_conocido_es_dudoso(): void
    {
        $this->fakeSources(movies: [$this->movie(604, 'Matrix Reloaded', 'The Matrix Reloaded', 2003)]);
        $this->assertSame('doubtful', $this->match(['title' => 'Matrix 2', 'year' => 2003, 'category' => 'peliculas'])['status']);

        $this->fakeSources(movies: [['release_date' => ''] + $this->movie(9, 'Hades', 'Hades', 2020)]);
        $this->assertSame('doubtful', $this->match(['title' => 'Hades', 'year' => 2020, 'category' => 'peliculas'])['status']);
    }

    public function test_sin_categoria_busca_en_peliculas_y_series_antes_que_en_juegos(): void
    {
        $this->fakeSources(
            movies: [$this->movie(1, 'Fargo', 'Fargo', 1996)],
            shows: [$this->show(2, 'Fargo', 'Fargo', 2014)],
            games: [$this->game(113112, 'Hades', 2020)],
        );

        $this->assertSame('doubtful', $this->match(['title' => 'Fargo'])['status']);
        $this->assertSame('tv:2', $this->match(['title' => 'Fargo', 'year' => 2014])['external_id']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'igdb.com'));
    }

    public function test_busca_los_juegos_en_igdb(): void
    {
        $this->fakeSources(games: [$this->game(113112, 'Hades', 2020)]);

        $this->assertSame(
            [
                'status' => 'found', 'category' => 'videojuegos', 'item_id' => null, 'external_id' => '113112',
                'match' => ['name' => 'Hades', 'year' => 2020, 'thumb' => null],
            ],
            $this->match(['title' => 'Hades', 'year' => 2020, 'category' => 'videojuegos'])
        );
    }

    public function test_un_fallo_temporal_de_la_fuente_no_se_convierte_en_no_encontrada(): void
    {
        Http::fake(['api.themoviedb.org/*' => Http::response(null, 503)]);

        $this->expectException(RequestException::class);
        $this->match(['title' => 'Matrix', 'imdb_id' => 'tt0133093']);
    }
}

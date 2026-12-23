<?php

namespace Tests\Feature\Votes;

use App\Models\Category;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * TMDB e IGDB simuladas para los tests de importación de valoraciones: devuelven los mismos resultados sea cual sea
 * la búsqueda, y la ficha de los que aparecen en ellos.
 */
trait FakesVoteImportSources
{
    /** @var array<string, Category> */
    protected array $categories = [];

    protected function setUpSources(): void
    {
        config([
            'catalog.user_agent' => 'KudosTest/1.0 (+https://kudos.test)',
            'catalog.providers.tmdb.token' => 'token-de-prueba',
            'catalog.providers.igdb.client_id' => 'id-de-prueba',
            'catalog.providers.igdb.client_secret' => 'secreto-de-prueba',
        ]);
        // Tiempo congelado y sincronizado con las esperas: los límites de las fuentes avanzan el reloj.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Cache::flush();

        foreach (['peliculas' => 'Películas', 'series' => 'Series', 'videojuegos' => 'Videojuegos'] as $slug => $name) {
            $this->categories[$slug] = $this->createCategory($slug, $name);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $find  Respuesta de /find por ID de IMDb
     * @param  list<string>  $failingPaths  Finales de las rutas que siempre dan error
     */
    protected function fakeSources(array $movies = [], array $shows = [], array $games = [], array $find = [], array $englishMovies = [], array $failingPaths = []): void
    {
        // Http::fake acumula respuestas: una segunda llamada en el mismo test tiene que sustituir a la primera.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($movies, $shows, $games, $find, $englishMovies, $failingPaths) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $isEnglish = ($query['language'] ?? '') === 'en-US';

            return match (true) {
                Str::endsWith($path, $failingPaths) => Http::response(null, 503),
                str_contains($path, '/genre/') => Http::response(['genres' => []]),
                str_contains($path, '/find/') => Http::response($find[basename($path)] ?? ['movie_results' => [], 'tv_results' => []]),
                str_ends_with($path, '/search/movie') => Http::response(['results' => $isEnglish ? $englishMovies : $movies]),
                str_ends_with($path, '/search/tv') => Http::response(['results' => $shows]),
                (bool) preg_match('#/3/movie/(\d+)$#', $path, $id) => $this->detail([...$movies, ...array_merge(...array_column($find, 'movie_results'))], (int) $id[1]),
                str_contains($path, '/oauth2/token') => Http::response(['access_token' => 'token', 'expires_in' => 5000000, 'token_type' => 'bearer']),
                str_ends_with($path, '/games') => Http::response($games),
                default => null,
            };
        });
    }

    private function detail(array $movies, int $id): mixed
    {
        $movie = array_column($movies, null, 'id')[$id] ?? null;

        return $movie === null ? Http::response(['status_code' => 34], 404) : Http::response($movie);
    }

    /** @return array<string, mixed> */
    protected function movie(int $id, string $title, string $originalTitle, int $year): array
    {
        return [
            'id' => $id, 'title' => $title, 'original_title' => $originalTitle, 'release_date' => "{$year}-06-01",
            'overview' => 'Una sinopsis en español para la prueba.', 'poster_path' => '/poster.jpg', 'genre_ids' => [], 'genres' => [],
        ];
    }

    /** @return array<string, mixed> */
    protected function show(int $id, string $name, string $originalName, int $year): array
    {
        return [
            'id' => $id, 'name' => $name, 'original_name' => $originalName, 'first_air_date' => "{$year}-06-01",
            'overview' => 'Una sinopsis en español para la prueba.', 'poster_path' => '/poster.jpg', 'genre_ids' => [],
        ];
    }

    /** @return array<string, mixed> */
    protected function game(int $id, string $name, int $year): array
    {
        return ['id' => $id, 'name' => $name, 'first_release_date' => strtotime("{$year}-06-01")];
    }
}

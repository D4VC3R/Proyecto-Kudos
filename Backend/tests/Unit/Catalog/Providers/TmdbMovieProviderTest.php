<?php

namespace Tests\Unit\Catalog\Providers;

use App\Catalog\CatalogItemData;
use App\Catalog\Providers\TmdbMovieProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;

class TmdbMovieProviderTest extends TestCase
{
    use FakesCatalogSources;

    private const DESCRIPTION = 'Thomas Anderson lleva una doble vida: de día es programador y de noche, un hacker llamado Neo. Un desconocido le revela la verdad sobre el mundo en el que vive.';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake(); // anula las esperas de los reintentos y del RateLimiter
    }

    private function provider(): TmdbMovieProvider
    {
        return app(TmdbMovieProvider::class);
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, mixed>
     */
    private function listPage(array $ids, int $totalPages = 1): array
    {
        return [
            'page' => 1,
            'total_pages' => $totalPages,
            'total_results' => count($ids),
            'results' => array_map(fn (int $id) => [
                'id' => $id,
                'title' => "Título {$id}",
                'original_title' => "Original {$id}",
                'genre_ids' => [18],
                'release_date' => '2026-01-01',
                'popularity' => 1.0,
            ], $ids),
        ];
    }

    /** Falsea un listado paginado: $pages es página => ids. */
    private function fakeList(array $pages, int $totalPages = 1): \Closure
    {
        return fn (Request $request) => Http::response(
            isset($pages[$request['page']])
                ? $this->listPage($pages[$request['page']], $totalPages)
                : $this->listPage([], $totalPages)
        );
    }

    public function test_la_clave_del_proveedor_es_tmdb(): void
    {
        $this->assertSame('tmdb', $this->provider()->key());
    }

    public function test_fetch_mapea_la_pelicula_completa(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json'))]);

        $data = $this->provider()->fetch('movie:603');

        $this->assertNotNull($data);
        $this->assertSame('tmdb', $data->provider);
        $this->assertSame('movie:603', $data->externalId);
        $this->assertSame('peliculas', $data->categorySlug);
        $this->assertSame('Matrix', $data->name);
        $this->assertSame('The Matrix', $data->originalTitle);
        $this->assertSame(self::DESCRIPTION, $data->description);
        $this->assertSame('tmdb', $data->descriptionSource);
        $this->assertSame('https://www.themoviedb.org/movie/603', $data->descriptionUrl);
        $this->assertSame('https://www.themoviedb.org/movie/603', $data->sourceUrl);
        $this->assertSame('1999-03-31', $data->releasedAt);
        $this->assertSame(85.123, $data->popularity);
        $this->assertSame('Q83495', $data->wikidataId);
        $this->assertSame([
            'year' => 1999,
            'genres' => ['Acción', 'Ciencia ficción'],
            'runtime' => 136,
            'directors' => ['Lana Wachowski', 'Lilly Wachowski'],
            'countries' => ['Estados Unidos'],
            'original_language' => 'Inglés',
        ], $data->attributes);
        $this->assertSame([
            [
                'url' => 'https://image.tmdb.org/t/p/w780/qK76PKQLd6zlMn0u83Ej9YQOqPL.jpg',
                'role' => 'poster',
                'license' => '© titular de derechos',
                'author' => null,
                'source_url' => 'https://www.themoviedb.org/movie/603',
            ],
            [
                'url' => 'https://image.tmdb.org/t/p/w1280/fNG7i7RqMErkcqhohV2a6cV1Ehy.jpg',
                'role' => 'banner',
                'license' => '© titular de derechos',
                'author' => null,
                'source_url' => 'https://www.themoviedb.org/movie/603',
            ],
        ], $data->images);
    }

    public function test_fetch_pide_en_una_sola_peticion_el_detalle_en_espanol_con_todo_lo_demas(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json'))]);

        $this->provider()->fetch('movie:603');

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.themoviedb.org/3/movie/603?')
            && $request['language'] === 'es-ES'
            && $request['append_to_response'] === 'external_ids,credits,images,videos,watch/providers'
            && $request['include_image_language'] === 'null'
            && str_starts_with($request['include_video_language'], 'es,en,ja,'));
        Http::assertSentCount(1); // el detalle no pide la lista de géneros
    }

    /** @param  array<string, mixed>  $overrides */
    private function fetchMovie(array $overrides): CatalogItemData
    {
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response([...$this->fixture('catalog/tmdb/movie-603-es.json'), ...$overrides])]);

        return $this->provider()->fetch('movie:603');
    }

    /** @return array<string, mixed> */
    private function video(string $key, string $language, bool $official = true, string $type = 'Trailer', string $site = 'YouTube'): array
    {
        return ['key' => $key, 'name' => "Vídeo {$key}", 'iso_639_1' => $language, 'official' => $official, 'type' => $type, 'site' => $site];
    }

    public function test_la_galeria_lleva_hasta_diez_fondos_sin_repetir_el_banner(): void
    {
        $paths = ['/fNG7i7RqMErkcqhohV2a6cV1Ehy.jpg', '/1.jpg', '/1.jpg', ...array_map(fn (int $i) => "/{$i}.jpg", range(2, 12))];

        $gallery = $this->fetchMovie(['images' => ['backdrops' => array_map(fn (string $path) => ['file_path' => $path], $paths)]])->gallery;

        $this->assertSame(array_map(fn (int $i) => [
            'thumb' => "https://image.tmdb.org/t/p/w780/{$i}.jpg",
            'large' => "https://image.tmdb.org/t/p/w1280/{$i}.jpg",
        ], range(1, 10)), $gallery);
    }

    public function test_sin_imagenes_ni_videos_no_hay_galeria_ni_trailer(): void
    {
        $data = $this->fetchMovie(['images' => ['backdrops' => []], 'videos' => ['results' => []]]);

        $this->assertSame([], $data->gallery);
        $this->assertNull($data->trailer);
    }

    public function test_agrupa_las_plataformas_de_espana(): void
    {
        $platform = fn (int $id, int $priority = 0) => [
            'provider_id' => $id, 'provider_name' => "Plataforma {$id}", 'logo_path' => "/{$id}.jpg", 'display_priority' => $priority,
        ];
        $expected = fn (int $id) => ['id' => $id, 'name' => "Plataforma {$id}", 'logo_url' => "https://image.tmdb.org/t/p/w92/{$id}.jpg"];

        $platforms = $this->fetchMovie(['watch/providers' => ['results' => [
            'US' => ['link' => 'https://www.themoviedb.org/movie/603-matrix/watch?locale=US', 'buy' => [$platform(9)]],
            'ES' => [
                'link' => 'https://www.themoviedb.org/movie/603-matrix/watch?locale=ES',
                'flatrate' => [$platform(1, 5), $platform(2, 1)],
                'free' => [$platform(3)],
                'ads' => [$platform(3), $platform(4)],
                'rent' => [['provider_name' => 'Sin id'], [...$platform(5), 'logo_path' => null]],
            ],
        ]]])->watchProviders;

        $this->assertSame([
            'link' => 'https://www.themoviedb.org/movie/603-matrix/watch?locale=ES',
            'subscription' => [$expected(2), $expected(1)],
            'free' => [$expected(3), $expected(4)],
            'rent' => [[...$expected(5), 'logo_url' => null]],
            'buy' => [],
        ], $platforms);
    }

    public function test_sin_plataformas_en_la_respuesta_no_se_sabe_donde_verla(): void
    {
        $this->assertNull($this->fetchMovie([])->watchProviders);
    }

    /** @param  list<array<int, mixed>>  $videos */
    #[TestWith([[['ingles00000', 'en'], ['original000', 'ko'], ['espanol0000', 'es', false]], 'espanol0000'], 'en español, aunque no sea oficial')]
    #[TestWith([[['ingles00000', 'en'], ['frances0000', 'fr'], ['original000', 'ko']], 'original000'], 'en el idioma original')]
    #[TestWith([[['frances0000', 'fr'], ['ingles00000', 'en']], 'ingles00000'], 'en inglés')]
    #[TestWith([[['frances0000', 'fr']], null], 'en otro idioma no vale')]
    #[TestWith([[['espanol0000', 'es', false], ['oficial0000', 'es']], 'oficial0000'], 'el oficial')]
    #[TestWith([[['teaser00000', 'es', true, 'Teaser'], ['ingles00000', 'en']], 'ingles00000'], 'solo de tipo Trailer')]
    #[TestWith([[['vimeo000000', 'es', true, 'Trailer', 'Vimeo'], ['ingles00000', 'en']], 'ingles00000'], 'solo de YouTube')]
    public function test_elige_el_trailer(array $videos, ?string $expected): void
    {
        $data = $this->fetchMovie([
            'original_language' => 'ko',
            'videos' => ['results' => array_map(fn (array $video) => $this->video(...$video), $videos)],
        ]);

        $this->assertSame($expected, $data->trailer['youtube_id'] ?? null);
    }

    public function test_el_trailer_lleva_su_nombre_y_su_idioma(): void
    {
        $data = $this->fetchMovie(['videos' => ['results' => [$this->video('Zd8Jw1Z_j4w', 'es')]]]);

        $this->assertSame(['youtube_id' => 'Zd8Jw1Z_j4w', 'name' => 'Vídeo Zd8Jw1Z_j4w', 'language' => 'es'], $data->trailer);
    }

    public function test_fetch_con_overview_vacio_deja_la_descripcion_a_null(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/550*' => Http::response($this->fixture('catalog/tmdb/movie-550-overview-vacio-es.json'))]);

        $data = $this->provider()->fetch('movie:550');

        $this->assertNotNull($data);
        $this->assertNull($data->description);
        $this->assertNull($data->descriptionSource);
        $this->assertNull($data->descriptionUrl);
        $this->assertNull($data->wikidataId);
        $this->assertCount(1, $data->images);
        $this->assertSame('poster', $data->images[0]['role']);
        $this->assertSame([
            'year' => 1999,
            'genres' => ['Drama'],
            'runtime' => 139,
            'directors' => ['David Fincher'],
            'countries' => ['Estados Unidos', 'Alemania'],
            'original_language' => 'Inglés',
        ], $data->attributes);

        // Nunca se pide otro idioma para rellenar la sinopsis.
        Http::assertNotSent(fn (Request $request) => ($request['language'] ?? null) !== 'es-ES');
        Http::assertSentCount(1);
    }

    public function test_fetch_de_un_404_devuelve_null(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/999999999*' => Http::response($this->fixture('catalog/tmdb/not-found.json'), 404)]);

        $this->assertNull($this->provider()->fetch('movie:999999999'));
        Http::assertSentCount(1); // un 404 no se reintenta
    }

    public function test_fetch_lanza_si_tmdb_falla_con_un_error_que_no_es_404(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response([], 503)]);

        $this->assertThrows(fn () => $this->provider()->fetch('movie:603'), RequestException::class);
        Http::assertSentCount(3);
    }

    public function test_fetch_rechaza_un_external_id_que_no_es_de_pelicula(): void
    {
        Http::fake();

        foreach (['tv:1399', '603', 'movie:abc', 'movie:0'] as $externalId) {
            $this->assertThrows(fn () => $this->provider()->fetch($externalId), InvalidArgumentException::class);
        }

        Http::assertNothingSent();
    }

    public function test_fetch_limita_la_direccion_a_tres_nombres_sin_repetir(): void
    {
        $payload = $this->fixture('catalog/tmdb/movie-603-es.json');
        $payload['credits']['crew'] = array_map(
            fn (string $name) => ['name' => $name, 'job' => 'Director'],
            ['A', 'B', 'A', 'C', 'D']
        );
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($payload)]);

        $data = $this->provider()->fetch('movie:603');

        $this->assertSame(['A', 'B', 'C'], $data->attributes['directors']);
    }

    public function test_fetch_omite_los_atributos_vacios(): void
    {
        $payload = $this->fixture('catalog/tmdb/movie-603-es.json');
        $payload['release_date'] = '';
        $payload['runtime'] = 0;
        $payload['production_countries'] = [];
        $payload['original_language'] = 'xx';
        $payload['credits']['crew'] = [];
        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($payload)]);

        $data = $this->provider()->fetch('movie:603');

        $this->assertNull($data->releasedAt);
        $this->assertSame(['genres' => ['Acción', 'Ciencia ficción']], $data->attributes);
    }

    public function test_search_devuelve_candidatos_con_los_generos_en_espanol(): void
    {
        Http::fake([
            'api.themoviedb.org/3/search/movie*' => Http::response($this->fixture('catalog/tmdb/search-movie-matrix-es.json')),
            'api.themoviedb.org/3/genre/movie/list*' => Http::response($this->fixture('catalog/tmdb/genre-movie-list-es.json')),
        ]);

        $results = $this->provider()->search('  matrix ');

        $this->assertCount(2, $results);

        $this->assertSame('movie:603', $results[0]->externalId);
        $this->assertSame('Matrix', $results[0]->name);
        $this->assertSame(['year' => 1999, 'genres' => ['Acción', 'Ciencia ficción']], $results[0]->attributes);
        $this->assertSame('tmdb', $results[0]->descriptionSource);
        $this->assertNull($results[0]->wikidataId);
        $this->assertCount(2, $results[0]->images);

        $this->assertSame('movie:604', $results[1]->externalId);
        $this->assertNull($results[1]->description);
        $this->assertSame(['Acción', 'Ciencia ficción', 'Aventura'], $results[1]->attributes['genres']);
        $this->assertCount(1, $results[1]->images);

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.themoviedb.org/3/search/movie?')
            && $request['query'] === 'matrix'
            && $request['include_adult'] === 'false'
            && $request['language'] === 'es-ES');
    }

    public function test_search_limita_a_diez_candidatos(): void
    {
        Http::fake([
            'api.themoviedb.org/3/search/movie*' => Http::response($this->listPage(range(1, 12))),
            'api.themoviedb.org/3/genre/movie/list*' => Http::response($this->fixture('catalog/tmdb/genre-movie-list-es.json')),
        ]);

        $this->assertCount(10, $this->provider()->search('titulo'));
    }

    public function test_search_con_texto_vacio_no_hace_peticiones(): void
    {
        Http::fake();

        $this->assertSame([], $this->provider()->search('   '));
        Http::assertNothingSent();
    }

    public function test_la_lista_de_generos_se_cachea_siete_dias(): void
    {
        Http::fake([
            'api.themoviedb.org/3/search/movie*' => Http::response($this->fixture('catalog/tmdb/search-movie-matrix-es.json')),
            'api.themoviedb.org/3/genre/movie/list*' => Http::response($this->fixture('catalog/tmdb/genre-movie-list-es.json')),
        ]);

        $this->provider()->search('matrix');
        $this->provider()->search('matrix');

        $this->assertSame(1, $this->countRequests('/genre/movie/list'));

        $this->travel(8)->days();
        $this->provider()->search('matrix');

        $this->assertSame(2, $this->countRequests('/genre/movie/list'));
    }

    public function test_fetch_new_combina_los_listados_sin_duplicados(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/now_playing*' => $this->fakeList([1 => [1, 2, 3]]),
            'api.themoviedb.org/3/movie/upcoming*' => $this->fakeList([1 => [3, 4]]),
            'api.themoviedb.org/3/movie/popular*' => $this->fakeList([1 => [1, 5, 6]]),
        ]);

        $items = iterator_to_array($this->provider()->fetchNew(), false);

        $this->assertSame(
            ['movie:1', 'movie:2', 'movie:3', 'movie:4', 'movie:5', 'movie:6'],
            $items
        );

        foreach (['now_playing', 'upcoming', 'popular'] as $list) {
            Http::assertSent(function (Request $request) use ($list) {
                return str_starts_with($request->url(), "https://api.themoviedb.org/3/movie/{$list}?")
                    && $request['region'] === 'ES'
                    && $request['page'] === 1;
            });
        }
    }

    public function test_fetch_new_pagina_hasta_el_limite_y_para(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/now_playing*' => $this->fakeList([1 => [1, 2]]),
            'api.themoviedb.org/3/movie/upcoming*' => Http::response($this->listPage([], 0)),
            'api.themoviedb.org/3/movie/popular*' => $this->fakeList([1 => [10, 11], 2 => [12, 13], 3 => [14, 15]], 5),
        ]);

        $items = LazyCollection::make(fn () => $this->provider()->fetchNew())->take(5)->all();

        $this->assertSame(
            ['movie:1', 'movie:2', 'movie:10', 'movie:11', 'movie:12'],
            $items
        );
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/movie/popular?') && $request['page'] === 2);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/movie/popular?') && $request['page'] === 3);
    }

    public function test_fetch_new_se_detiene_al_agotar_los_listados(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/now_playing*' => $this->fakeList([1 => [1, 2]]),
            'api.themoviedb.org/3/movie/upcoming*' => $this->fakeList([1 => [3, 4]]),
            'api.themoviedb.org/3/movie/popular*' => $this->fakeList([1 => [5, 6]]),
        ]);

        $this->assertCount(6, iterator_to_array($this->provider()->fetchNew(), false));

        foreach (['now_playing', 'upcoming', 'popular'] as $list) {
            $this->assertSame(1, $this->countRequests("/movie/{$list}?"), "El listado {$list} se pide una sola vez.");
        }
    }

    public function test_los_atributos_cumplen_el_attribute_schema(): void
    {
        foreach (TmdbMovieProvider::ATTRIBUTE_SCHEMA as $entry) {
            $this->assertSame(['key', 'label', 'type', 'filterable', 'show_in_card'], array_keys($entry));
            $this->assertContains($entry['type'], ['string', 'integer', 'minutes', 'date', 'tags', 'coordinates', 'url']);
        }

        Http::fake(['api.themoviedb.org/3/movie/603*' => Http::response($this->fixture('catalog/tmdb/movie-603-es.json'))]);

        $data = $this->provider()->fetch('movie:603');

        $this->assertSame(
            array_column(TmdbMovieProvider::ATTRIBUTE_SCHEMA, 'key'),
            array_keys($data->attributes)
        );
    }

    public function test_reconoce_solo_sus_external_ids(): void
    {
        Http::fake();
        $provider = $this->provider();

        $this->assertTrue($provider->recognizes('movie:603'));
        $this->assertFalse($provider->recognizes('tv:1399'));
        $this->assertFalse($provider->recognizes('movie:0'));
        $this->assertFalse($provider->recognizes('603'));

        Http::assertNothingSent();
    }

    public function test_las_personas_son_los_directores_y_los_diez_primeros_del_reparto(): void
    {
        $actor = fn (int $order) => ['id' => 100 + $order, 'name' => "Actor {$order}", 'character' => "Papel {$order}", 'profile_path' => "/{$order}.jpg", 'order' => $order];

        $people = $this->fetchMovie(['credits' => [
            'cast' => [...array_map($actor, range(11, 0)), ['name' => 'Sin id', 'order' => 0]],
            'crew' => [
                ['id' => 1, 'name' => 'Directora', 'job' => 'Director', 'profile_path' => null],
                ['id' => 2, 'name' => 'Productor', 'job' => 'Producer'],
            ],
        ]])->people;

        $this->assertSame([
            ['id' => 1, 'name' => 'Directora', 'photo_path' => null, 'role' => 'director', 'character' => null, 'position' => 0],
            ...array_map(fn (int $order) => [
                'id' => 100 + $order,
                'name' => "Actor {$order}",
                'photo_path' => "/{$order}.jpg",
                'role' => 'cast',
                'character' => "Papel {$order}",
                'position' => $order,
            ], range(0, 9)),
        ], $people);
    }
}

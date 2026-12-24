<?php

namespace Tests\Feature\Items;

use App\Catalog\Providers\TmdbMovieProvider;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Plataformas de vídeo del catálogo: su lista (GET /api/watch-providers) y el filtro watch_providers[] de GET /api/items.
 */
class WatchProvidersTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private const NETFLIX = ['id' => 8, 'name' => 'Netflix', 'logo_url' => null];

    private const FILMIN = ['id' => 63, 'name' => 'Filmin', 'logo_url' => null];

    private const RTVE = ['id' => 541, 'name' => 'RTVE Play', 'logo_url' => null];

    private function watchProviders(array $groups): array
    {
        return ['link' => 'https://www.themoviedb.org/movie/1/watch', 'subscription' => [], 'free' => [], 'rent' => [], 'buy' => [], ...$groups];
    }

    private function listItems(array $query): TestResponse
    {
        return $this->getJson('/api/items?'.http_build_query(['sort_by' => 'name', 'sort_order' => 'asc', ...$query]))->assertOk();
    }

    public function test_la_lista_va_de_mas_a_menos_titulos_visibles(): void
    {
        $movies = $this->createCategory('peliculas');
        $series = $this->createCategory('series', 'Series');
        $this->createItem($movies, ['watch_providers' => $this->watchProviders(['subscription' => [self::RTVE]])]);
        // En los dos grupos a la vez cuenta como un solo título; el alquiler y la compra no cuentan.
        $this->createItem($series, ['watch_providers' => $this->watchProviders([
            'subscription' => [self::RTVE, self::NETFLIX],
            'free' => [self::RTVE, self::FILMIN],
            'rent' => [['id' => 2, 'name' => 'Apple TV', 'logo_url' => null]],
            'buy' => [['id' => 2, 'name' => 'Apple TV', 'logo_url' => null]],
        ])]);
        $this->createItem($movies, ['watch_providers' => $this->watchProviders(['subscription' => [self::NETFLIX]]), 'status' => Item::STATUS_INACTIVE]);
        $this->createItem($movies, ['watch_providers' => []]);
        $this->createItem($movies);

        $this->getJson('/api/watch-providers')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => 541, 'name' => 'RTVE Play'],
                ['id' => 63, 'name' => 'Filmin'],
                ['id' => 8, 'name' => 'Netflix'],
            ]]);
    }

    public function test_filtra_por_suscripcion_o_gratis_en_alguna_de_las_plataformas(): void
    {
        $movies = $this->createCategory('peliculas');
        $this->createItem($movies, ['name' => 'De suscripción', 'watch_providers' => $this->watchProviders(['subscription' => [self::FILMIN, self::NETFLIX]])]);
        $this->createItem($movies, ['name' => 'Gratis', 'watch_providers' => $this->watchProviders(['free' => [self::RTVE]])]);
        $this->createItem($movies, ['name' => 'De alquiler y compra', 'watch_providers' => $this->watchProviders(['rent' => [self::NETFLIX], 'buy' => [self::NETFLIX]])]);
        $this->createItem($movies, ['name' => 'En ninguna', 'watch_providers' => []]);
        $this->createItem($movies, ['name' => 'Sin consultar']);

        $this->assertSame(['De suscripción'], $this->listItems(['watch_providers' => [8]])->json('data.*.name'));
        $this->assertSame(['De suscripción', 'Gratis'], $this->listItems(['watch_providers' => [8, 541]])->json('data.*.name'));
        $this->assertSame([], $this->listItems(['watch_providers' => [999]])->json('data.*.name'));
    }

    public function test_el_filtro_se_combina_con_los_demas(): void
    {
        $movies = $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $series = $this->createCategory('series', 'Series');
        $onNetflix = ['attributes' => ['genres' => ['Drama']], 'watch_providers' => $this->watchProviders(['subscription' => [self::NETFLIX]])];
        $this->createItem($movies, [...$onNetflix, 'name' => 'Drama en Netflix']);
        $this->createItem($movies, [...$onNetflix, 'name' => 'Comedia en Netflix', 'attributes' => ['genres' => ['Comedia']]]);
        $this->createItem($movies, [...$onNetflix, 'name' => 'Drama en ninguna', 'watch_providers' => []]);
        $this->createItem($movies, [...$onNetflix, 'name' => 'Otra en Netflix']);
        $this->createItem($series, [...$onNetflix, 'name' => 'Serie: drama en Netflix']);

        $response = $this->listItems([
            'category_slug' => 'peliculas',
            'search' => 'drama',
            'filters' => ['genres' => 'Drama'],
            'watch_providers' => [8],
        ]);

        $this->assertSame(['Drama en Netflix'], $response->json('data.*.name'));
    }

    #[DataProvider('plataformas_no_validas')]
    public function test_unas_plataformas_no_validas_responden_422(string $query, string $field, string $message): void
    {
        $response = $this->getJson('/api/items?'.$query)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error');

        $this->assertSame([$message], $response->json('error.details')[$field] ?? null);
    }

    public static function plataformas_no_validas(): array
    {
        return [
            'no es una lista' => ['watch_providers=8', 'watch_providers', 'Las plataformas deben enviarse como watch_providers[]=id.'],
            'no es un id' => ['watch_providers[]=8&watch_providers[]=Netflix', 'watch_providers.1', 'Alguna de las plataformas no es válida.'],
            'demasiadas' => [http_build_query(['watch_providers' => range(1, 101)]), 'watch_providers', 'No se pueden pedir más de 100 plataformas.'],
        ];
    }
}

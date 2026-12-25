<?php

namespace Tests\Feature\Items;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Filtros de GET /api/items: la categoría (por id o por slug, que se resuelve a category_id antes de consultar los ítems),
 * sus atributos filtrables con filters[clave]=valor y discoverable.
 */
class ItemFiltersTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    private const PLACES_SCHEMA = [
        ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
    ];

    private function listItems(array $query): TestResponse
    {
        return $this->getJson('/api/items?'.http_build_query($query));
    }

    private function assertNames(array $expected, TestResponse $response): void
    {
        $response->assertOk();
        $this->assertSame($expected, $response->json('data.*.name'));
    }

    private function assertFilterError(string $field, string $message, TestResponse $response): void
    {
        $response->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
        $this->assertSame([$message], $response->json('error.details')[$field] ?? null);
    }

    public function test_filtra_por_un_atributo_de_etiquetas(): void
    {
        $movies = $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $this->createItem($movies, ['name' => 'Alien', 'attributes' => ['genres' => ['Terror', 'Ciencia ficción']]]);
        $this->createItem($movies, ['name' => 'Blade Runner', 'attributes' => ['genres' => ['Ciencia ficción']]]);
        $this->createItem($movies, ['name' => 'Casablanca', 'attributes' => ['genres' => ['Drama']]]);
        $this->createItem($movies, ['name' => 'Sin atributos']);

        $query = ['filters' => ['genres' => 'Ciencia ficción'], 'sort_by' => 'name', 'sort_order' => 'asc'];

        $this->assertNames(['Alien', 'Blade Runner'], $this->listItems([...$query, 'category_slug' => 'peliculas']));
        $this->assertNames(['Alien', 'Blade Runner'], $this->listItems([...$query, 'category_id' => $movies->id]));
    }

    public function test_filtra_por_un_atributo_de_texto(): void
    {
        $places = $this->createCategory('destinos', attrs: ['attribute_schema' => self::PLACES_SCHEMA]);
        $this->createItem($places, ['name' => 'Sevilla', 'attributes' => ['kind' => 'Ciudad', 'country' => 'España']]);
        $this->createItem($places, ['name' => 'Lisboa', 'attributes' => ['kind' => 'Ciudad', 'country' => 'Portugal']]);

        $this->assertNames(['Sevilla'], $this->listItems(['category_slug' => 'destinos', 'filters' => ['country' => 'España']]));
        // El valor es exacto, no un fragmento.
        $this->assertNames([], $this->listItems(['category_slug' => 'destinos', 'filters' => ['country' => 'Espa']]));
    }

    public function test_varias_claves_se_exigen_todas(): void
    {
        $games = $this->createCategory('videojuegos', attrs: ['attribute_schema' => IgdbGameProvider::ATTRIBUTE_SCHEMA]);
        $this->createItem($games, ['name' => 'Hades', 'attributes' => ['genres' => ['Rol', 'Indie'], 'platforms' => ['PC', 'Switch']]]);
        $this->createItem($games, ['name' => 'Bloodborne', 'attributes' => ['genres' => ['Rol'], 'platforms' => ['PS4']]]);
        $this->createItem($games, ['name' => 'Tetris', 'attributes' => ['genres' => ['Puzle'], 'platforms' => ['PC']]]);

        $this->assertNames(['Hades'], $this->listItems([
            'category_slug' => 'videojuegos',
            'filters' => ['genres' => 'Rol', 'platforms' => 'PC'],
        ]));
    }

    public function test_el_filtro_se_combina_con_la_busqueda_el_orden_y_discoverable(): void
    {
        $movies = $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $drama = ['attributes' => ['genres' => ['Drama']]];
        $this->createItem($movies, ['name' => 'El padrino', ...$drama]);
        $this->createItem($movies, ['name' => 'El padrino II', ...$drama]);
        $this->createItem($movies, ['name' => 'El padrino pobre', 'images' => [], 'description' => null, ...$drama]);
        $this->createItem($movies, ['name' => 'Padrino por sorpresa', 'attributes' => ['genres' => ['Comedia']]]);
        $this->createItem($movies, ['name' => 'Casablanca', ...$drama]);

        $this->assertNames(['El padrino II', 'El padrino'], $this->listItems([
            'category_slug' => 'peliculas',
            'filters' => ['genres' => 'Drama'],
            'search' => 'padrino',
            'sort_by' => 'name',
            'sort_order' => 'desc',
            'discoverable' => 1,
        ]));
    }

    public function test_la_consulta_usa_la_contencion_del_indice_gin(): void
    {
        $this->createCategory('videojuegos', attrs: ['attribute_schema' => IgdbGameProvider::ATTRIBUTE_SCHEMA]);

        $this->countQueries(fn () => $this->listItems(['category_slug' => 'videojuegos', 'filters' => ['genres' => 'Acción', 'platforms' => 'PC']])->assertOk());

        $query = collect(DB::getQueryLog())->sole(fn (array $query) => str_starts_with($query['query'], 'select * from "items"'));
        $this->assertStringContainsString('("attributes")::jsonb @> ?', $query['query']);
        $this->assertContains('{"genres":["Acción"],"platforms":["PC"]}', $query['bindings']);
    }

    /**
     * year es filtrable, pero numérico; directors es de etiquetas, pero no filtrable; mood no está en el esquema.
     */
    #[DataProvider('claves_no_admitidas')]
    public function test_una_clave_que_no_es_filtrable_responde_422(string $key): void
    {
        $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);

        $this->assertFilterError(
            'filters',
            'Esta categoría solo admite estos filtros: genres, countries, original_language.',
            $this->listItems(['category_slug' => 'peliculas', 'filters' => ['genres' => 'Drama', $key => '1999']]),
        );
    }

    public static function claves_no_admitidas(): array
    {
        return ['numérica' => ['year'], 'no filtrable' => ['directors'], 'fuera del esquema' => ['mood']];
    }

    public function test_una_categoria_sin_atributos_filtrables_no_admite_filtros(): void
    {
        $this->createCategory('musica', 'Música');

        $this->assertFilterError(
            'filters',
            'Esta categoría no admite filtros.',
            $this->listItems(['category_slug' => 'musica', 'filters' => ['genres' => 'Rock']]),
        );
    }

    public function test_un_filtro_sin_categoria_responde_422(): void
    {
        $this->assertFilterError(
            'filters',
            'Para filtrar por atributos hay que indicar la categoría.',
            $this->listItems(['filters' => ['genres' => 'Drama']]),
        );
    }

    #[DataProvider('categorias_no_validas')]
    public function test_un_filtro_con_una_categoria_no_valida_solo_da_el_error_de_la_categoria(string $field, string $value): void
    {
        $response = $this->listItems([$field => $value, 'filters' => ['genres' => 'Drama']])->assertUnprocessable();

        $this->assertSame([$field], array_keys($response->json('error.details')));
    }

    public static function categorias_no_validas(): array
    {
        return [
            'slug que no existe' => ['category_slug', 'no-existe'],
            'id que no es un UUID' => ['category_id', 'abc'],
            'id que no existe' => ['category_id', '00000000-0000-4000-8000-000000000000'],
        ];
    }

    #[DataProvider('valores_no_validos')]
    public function test_un_valor_no_valido_responde_422(string $value, string $message): void
    {
        $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);

        $this->assertFilterError(
            'filters.genres',
            $message,
            $this->getJson('/api/items?category_slug=peliculas&filters[genres]'.$value),
        );
    }

    public static function valores_no_validos(): array
    {
        return [
            'varios valores' => ['[]=Drama', 'Cada filtro admite un solo valor, de texto.'],
            'vacío' => ['=', 'El filtro no puede estar vacío.'],
            'carácter nulo' => ['=Dra%00ma', 'El filtro contiene caracteres no válidos.'],
            'UTF-8 no válido' => ['=Dra%FFma', 'El filtro contiene caracteres no válidos.'],
        ];
    }

    public function test_filters_tiene_que_ser_un_array(): void
    {
        $this->assertFilterError(
            'filters',
            'Los filtros deben enviarse como filters[clave]=valor.',
            $this->getJson('/api/items?category_slug=peliculas&filters=Drama'),
        );
    }

    #[TestWith(['category_slug', 'slug'])]
    #[TestWith(['category_id', 'id'])]
    public function test_filtrar_por_categoria_devuelve_solo_sus_items(string $parameter, string $column): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category, ['name' => 'Matrix']);
        $this->createItem($this->createCategory('series', 'Series'), ['name' => 'Dark']);

        $this->getJson("/api/items?{$parameter}={$category->$column}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $item->id);
    }

    public function test_la_consulta_de_items_filtra_por_category_id_y_no_por_el_slug(): void
    {
        $this->createItem($this->createCategory());

        $this->countQueries(fn () => $this->getJson('/api/items?category_slug=peliculas')->assertOk());

        $itemQueries = array_values(preg_grep('/^select \* from "items"/', array_column(DB::getQueryLog(), 'query')));
        $this->assertCount(1, $itemQueries);
        $this->assertStringContainsString('"category_id" in (?)', $itemQueries[0]);
        $this->assertStringNotContainsString('"slug"', $itemQueries[0]);
    }

    #[DataProvider('ids_no_validos')]
    public function test_un_category_id_no_valido_responde_422(string $query, string $message): void
    {
        $this->getJson("/api/items?{$query}")
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details', ['category_id' => [$message]]);
    }

    public static function ids_no_validos(): array
    {
        return [
            'no es un UUID' => ['category_id=abc', 'El campo categoría debe ser un UUID válido.'],
            'una lista' => ['category_id[]=abc', 'El campo categoría debe ser un UUID válido.'],
            'un UUID sin categoría' => ['category_id=00000000-0000-4000-8000-000000000000', 'El valor seleccionado en categoría no es válido.'],
        ];
    }

    private function createCompleteAndPoorItems(): void
    {
        $category = $this->createCategory('peliculas', 'Películas');
        $this->createItem($category, ['name' => 'Ficha completa']);
        $this->createItem($category, ['name' => 'Ficha pobre', 'images' => [], 'description' => 'Item importado.']);
    }

    public function test_una_ficha_pobre_no_aparece_con_discoverable(): void
    {
        $this->createCompleteAndPoorItems();

        $response = $this->getJson('/api/items?category_slug=peliculas&sort_by=vote_avg&sort_order=desc&per_page=20&discoverable=1');

        $response->assertOk();
        $this->assertSame(['Ficha completa'], $response->json('data.*.name'));
    }

    public function test_una_ficha_pobre_si_aparece_en_explorar_y_en_la_busqueda(): void
    {
        $this->createCompleteAndPoorItems();

        $response = $this->getJson('/api/items?category_slug=peliculas&sort_by=vote_avg&sort_order=desc&per_page=20');

        $response->assertOk();
        $this->assertEqualsCanonicalizing(['Ficha completa', 'Ficha pobre'], $response->json('data.*.name'));

        $search = $this->getJson('/api/items?search=pobre');

        $search->assertOk();
        $this->assertSame(['Ficha pobre'], $search->json('data.*.name'));
    }

    public function test_discoverable_debe_ser_booleano(): void
    {
        $this->getJson('/api/items?discoverable=quizas')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['discoverable']]]);
    }

    public function test_el_umbral_de_descubrimiento_es_configurable(): void
    {
        $this->createCompleteAndPoorItems();
        config(['catalog.min_quality_for_discovery' => 90]);

        $response = $this->getJson('/api/items?discoverable=1');

        $response->assertOk();
        $this->assertSame([], $response->json('data.*.name'));
    }
}

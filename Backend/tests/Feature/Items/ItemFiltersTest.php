<?php

namespace Tests\Feature\Items;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\User;
use App\Models\Vote;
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
 * sus atributos filtrables con filters[clave]=valor, la nota, el año, la duración, lo ya valorado y discoverable.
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

    public function test_varios_valores_de_un_atributo_encuentran_los_que_tienen_alguno(): void
    {
        $games = $this->createCategory('videojuegos', attrs: ['attribute_schema' => IgdbGameProvider::ATTRIBUTE_SCHEMA]);
        $this->createItem($games, ['name' => 'Bloodborne', 'attributes' => ['genres' => ['Rol'], 'platforms' => ['PS4']]]);
        $this->createItem($games, ['name' => 'Hades', 'attributes' => ['genres' => ['Rol', 'Indie'], 'platforms' => ['PC']]]);
        $this->createItem($games, ['name' => 'Portal', 'attributes' => ['genres' => ['Puzle'], 'platforms' => ['PC']]]);
        $this->createItem($games, ['name' => 'Quake', 'attributes' => ['genres' => ['Acción'], 'platforms' => ['PC']]]);
        $query = ['category_slug' => 'videojuegos', 'sort_by' => 'name', 'sort_order' => 'asc'];

        $this->assertNames(['Bloodborne', 'Hades', 'Portal'], $this->listItems([...$query, 'filters' => ['genres' => ['Rol', 'Puzle']]]));
        $this->assertNames(['Hades', 'Portal'], $this->listItems([...$query, 'filters' => ['genres' => ['Rol', 'Puzle'], 'platforms' => 'PC']]));
    }

    public function test_filtra_series_por_su_estado(): void
    {
        $series = $this->createCategory('series', attrs: ['attribute_schema' => TmdbTvProvider::ATTRIBUTE_SCHEMA]);
        $this->createItem($series, ['name' => 'Dark', 'attributes' => ['status' => 'Finalizada']]);
        $this->createItem($series, ['name' => 'Firefly', 'attributes' => ['status' => 'Cancelada']]);
        $this->createItem($series, ['name' => 'Los Simpson', 'attributes' => ['status' => 'En emisión']]);
        $query = ['category_slug' => 'series', 'sort_by' => 'name', 'sort_order' => 'asc'];

        $this->assertNames(['Los Simpson'], $this->listItems([...$query, 'filters' => ['status' => 'En emisión']]));
        $this->assertNames(['Dark', 'Firefly'], $this->listItems([...$query, 'filters' => ['status' => ['Finalizada', 'Cancelada']]]));
    }

    public function test_min_score_compara_con_la_nota_redondeada_de_la_tarjeta(): void
    {
        $movies = $this->createCategory();
        $this->createItem($movies, ['name' => 'Se lee 80', 'vote_avg' => 79.5, 'vote_count' => 2]);
        $this->createItem($movies, ['name' => 'Se lee 79', 'vote_avg' => 79.4, 'vote_count' => 2]);
        $this->createItem($movies, ['name' => 'Un cero', 'vote_avg' => 0, 'vote_count' => 1]);
        $this->createItem($movies, ['name' => 'Sin nota']);
        $query = ['sort_by' => 'name', 'sort_order' => 'asc'];

        $this->assertNames(['Se lee 80'], $this->listItems([...$query, 'min_score' => 80]));
        $this->assertNames(['Se lee 79', 'Se lee 80', 'Un cero'], $this->listItems([...$query, 'min_score' => 0]));
    }

    #[TestWith([['year_from' => 1980], ['Alien 3', 'Aliens']])]
    #[TestWith([['year_to' => 1986], ['Alien', 'Aliens']])]
    #[TestWith([['year_from' => 1986, 'year_to' => 1986], ['Aliens']])]
    public function test_el_rango_de_anos_incluye_los_extremos_y_quita_los_titulos_sin_fecha(array $range, array $expected): void
    {
        $movies = $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $this->createItem($movies, ['name' => 'Alien', 'released_at' => '1979-05-25']);
        $this->createItem($movies, ['name' => 'Aliens', 'released_at' => '1986-12-31']);
        $this->createItem($movies, ['name' => 'Alien 3', 'released_at' => '1992-01-01']);
        $this->createItem($movies, ['name' => 'Sin fecha', 'released_at' => null]);
        $query = ['sort_by' => 'name', 'sort_order' => 'asc', ...$range];

        $this->assertEqualsCanonicalizing($expected, $this->listItems([...$query, 'category_slug' => 'peliculas'])->assertOk()->json('data.*.name'));
        $this->assertEqualsCanonicalizing($expected, $this->listItems($query)->assertOk()->json('data.*.name'));
    }

    #[TestWith([['runtime_min' => 100], ['Larga', 'Media']])]
    #[TestWith([['runtime_max' => 100], ['Corta', 'Media']])]
    #[TestWith([['runtime_min' => 100, 'runtime_max' => 100], ['Media']])]
    public function test_el_rango_de_duracion_incluye_los_extremos_y_quita_los_titulos_sin_ella(array $range, array $expected): void
    {
        $movies = $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $this->createItem($movies, ['name' => 'Corta', 'attributes' => ['runtime' => 80]]);
        $this->createItem($movies, ['name' => 'Media', 'attributes' => ['runtime' => 100]]);
        $this->createItem($movies, ['name' => 'Larga', 'attributes' => ['runtime' => 180]]);
        $this->createItem($movies, ['name' => 'Sin duración']);
        $this->createItem($movies, ['name' => 'Con otra forma', 'attributes' => ['runtime' => '100']]);

        $this->assertNames($expected, $this->listItems(['category_slug' => 'peliculas', 'sort_by' => 'name', 'sort_order' => 'asc', ...$range]));
    }

    #[TestWith(['year_to', ['year_from' => 2000, 'year_to' => 1999], 'El campo año final debe ser mayor o igual que 2000.'])]
    #[TestWith(['runtime_max', ['runtime_min' => 100, 'runtime_max' => 90], 'El campo duración máxima debe ser mayor o igual que 100.'])]
    #[TestWith(['year_from', ['year_from' => 999], 'El campo año inicial debe estar entre 1000 y 9999.'])]
    #[TestWith(['min_score', ['min_score' => 101], 'El campo nota mínima debe estar entre 0 y 100.'])]
    #[TestWith(['unrated', ['unrated' => 'quizas'], 'El campo sin valorar debe ser verdadero o falso.'])]
    public function test_un_rango_o_una_nota_no_validos_responden_422(string $field, array $query, string $message): void
    {
        $this->assertFilterError($field, $message, $this->listItems($query));
    }

    #[TestWith(['runtime_min', 'Esta categoría no admite el filtro de duración.'])]
    #[TestWith(['runtime_max', 'Esta categoría no admite el filtro de duración.'])]
    #[TestWith(['year_from', 'Esta categoría no admite el filtro de año de estreno.'])]
    #[TestWith(['year_to', 'Esta categoría no admite el filtro de año de estreno.'])]
    public function test_un_rango_que_no_es_de_la_categoria_responde_422(string $field, string $message): void
    {
        $this->createCategory('destinos', attrs: ['attribute_schema' => WikidataPlaceProvider::ATTRIBUTE_SCHEMA]);

        $this->assertFilterError($field, $message, $this->listItems(['category_slug' => 'destinos', $field => 2000]));
    }

    public function test_unrated_quita_lo_que_tiene_cualquier_voto_propio(): void
    {
        $movies = $this->createCategory();
        $user = User::factory()->create();
        Vote::factory()->byUser($user)->forItem($this->createItem($movies, ['name' => 'Valorada']))->rated(80)->create();
        Vote::factory()->byUser($user)->forItem($this->createItem($movies, ['name' => 'Pendiente']))->create(['type' => Vote::TYPE_WANT, 'rating' => null]);
        Vote::factory()->byUser($user)->forItem($this->createItem($movies, ['name' => 'No me interesa']))->create(['type' => Vote::TYPE_NOT_INTERESTED, 'rating' => null]);
        Vote::factory()->forItem($this->createItem($movies, ['name' => 'Valorada por otra persona']))->rated(80)->create();
        $this->createItem($movies, ['name' => 'Sin votos']);
        $query = ['sort_by' => 'name', 'sort_order' => 'asc', 'unrated' => 1];

        $this->listItems($query)->assertOk()->assertJsonCount(5, 'data');

        $this->actingAs($user);
        $this->assertNames(['Sin votos', 'Valorada por otra persona'], $this->listItems($query));
        $this->listItems([...$query, 'unrated' => 0])->assertOk()->assertJsonCount(5, 'data');
    }

    public function test_todos_los_filtros_se_combinan_tambien_al_paginar(): void
    {
        $movies = $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $user = User::factory()->create();
        $create = fn (string $name, array $attributes = [], array $attrs = []) => $this->createItem($movies, [
            'name' => $name, 'released_at' => '1995-06-01', 'vote_avg' => 85, 'vote_count' => 3,
            'attributes' => ['genres' => ['Drama'], 'runtime' => 110, 'countries' => ['España'], 'original_language' => 'es', ...$attributes],
            ...$attrs,
        ]);
        $create('Primera', attrs: ['released_at' => '1999-12-31']);
        $create('Segunda', ['genres' => ['Comedia']]);
        $create('Otro género', ['genres' => ['Terror']]);
        $create('Otro país', ['countries' => ['Francia']]);
        $create('Otro idioma', ['original_language' => 'fr']);
        $create('Otra duración', ['runtime' => 200]);
        $create('Otro año', attrs: ['released_at' => '2001-01-01']);
        $create('Otra nota', attrs: ['vote_avg' => 50]);
        Vote::factory()->byUser($user)->forItem($create('Ya valorada'))->rated(80)->create();

        $this->actingAs($user);
        $query = [
            'category_slug' => 'peliculas', 'sort_by' => 'released', 'per_page' => 1, 'unrated' => 1, 'min_score' => 80,
            'year_from' => 1990, 'year_to' => 1999, 'runtime_min' => 90, 'runtime_max' => 120,
            'filters' => ['genres' => ['Drama', 'Comedia'], 'countries' => 'España', 'original_language' => ['es']],
        ];

        $this->assertNames(['Primera'], $this->listItems($query));
        $second = $this->listItems([...$query, 'page' => 2]);
        $this->assertNames(['Segunda'], $second);
        $second->assertJsonPath('meta.has_more', false);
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
        $this->assertContains('{"genres":["Acción"]}', $query['bindings']);
        $this->assertContains('{"platforms":["PC"]}', $query['bindings']);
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
            'vacío' => ['=', 'El filtro no puede estar vacío.'],
            'carácter nulo' => ['=Dra%00ma', 'El filtro contiene caracteres no válidos.'],
            'UTF-8 no válido' => ['=Dra%FFma', 'El filtro contiene caracteres no válidos.'],
        ];
    }

    #[DataProvider('listas_no_validas')]
    public function test_un_valor_no_valido_en_una_lista_responde_422(string $value, string $message): void
    {
        $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);

        $this->assertFilterError(
            'filters.genres.1',
            $message,
            $this->getJson('/api/items?category_slug=peliculas&filters[genres][0]=Drama&filters[genres][1]'.$value),
        );
    }

    public static function listas_no_validas(): array
    {
        return [
            'vacío' => ['=', 'El filtro no puede estar vacío.'],
            'otra lista' => ['[]=Comedia', 'Cada valor del filtro debe ser un texto.'],
            'carácter nulo' => ['=Dra%00ma', 'El filtro contiene caracteres no válidos.'],
        ];
    }

    public function test_un_atributo_admite_un_numero_maximo_de_valores(): void
    {
        config(['discovery.filters.max_selected_values' => 2]);
        $this->createCategory('peliculas', attrs: ['attribute_schema' => TmdbMovieProvider::ATTRIBUTE_SCHEMA]);
        $query = fn (array $genres) => ['category_slug' => 'peliculas', 'filters' => ['genres' => $genres]];

        $this->listItems($query(['Drama', 'Comedia']))->assertOk();
        $this->assertFilterError('filters.genres', 'Cada filtro admite entre 1 y 2 valores.', $this->listItems($query(['Drama', 'Comedia', 'Terror'])));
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

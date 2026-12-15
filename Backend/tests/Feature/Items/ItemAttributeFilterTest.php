<?php

namespace Tests\Feature\Items;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Models\Category;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Filtro del listado por los atributos filtrables de la categoría: GET /api/items?filters[clave]=valor.
 */
class ItemAttributeFilterTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private const PLACES_SCHEMA = [
        ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
    ];

    private function categoryWithSchema(string $slug, array $schema): Category
    {
        $category = $this->createCategory($slug, ucfirst($slug));
        $category->update(['attribute_schema' => $schema]);

        return $category;
    }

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
        $movies = $this->categoryWithSchema('peliculas', TmdbMovieProvider::ATTRIBUTE_SCHEMA);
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
        $places = $this->categoryWithSchema('destinos', self::PLACES_SCHEMA);
        $this->createItem($places, ['name' => 'Sevilla', 'attributes' => ['kind' => 'Ciudad', 'country' => 'España']]);
        $this->createItem($places, ['name' => 'Lisboa', 'attributes' => ['kind' => 'Ciudad', 'country' => 'Portugal']]);

        $this->assertNames(['Sevilla'], $this->listItems(['category_slug' => 'destinos', 'filters' => ['country' => 'España']]));
        // El valor es exacto, no un fragmento.
        $this->assertNames([], $this->listItems(['category_slug' => 'destinos', 'filters' => ['country' => 'Espa']]));
    }

    public function test_varias_claves_se_exigen_todas(): void
    {
        $games = $this->categoryWithSchema('videojuegos', IgdbGameProvider::ATTRIBUTE_SCHEMA);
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
        $movies = $this->categoryWithSchema('peliculas', TmdbMovieProvider::ATTRIBUTE_SCHEMA);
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
        $this->categoryWithSchema('videojuegos', IgdbGameProvider::ATTRIBUTE_SCHEMA);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            if (Str::startsWith($query->sql, 'select * from "items"')) {
                $queries[] = $query;
            }
        });

        $this->listItems(['category_slug' => 'videojuegos', 'filters' => ['genres' => 'Acción', 'platforms' => 'PC']])->assertOk();

        $this->assertCount(1, $queries);
        $this->assertStringContainsString('("attributes")::jsonb @> ?', $queries[0]->sql);
        $this->assertContains('{"genres":["Acción"],"platforms":["PC"]}', $queries[0]->bindings);
    }

    /**
     * year es filtrable, pero numérico; directors es de etiquetas, pero no filtrable; mood no está en el esquema.
     */
    #[DataProvider('claves_no_admitidas')]
    public function test_una_clave_que_no_es_filtrable_responde_422(string $key): void
    {
        $this->categoryWithSchema('peliculas', TmdbMovieProvider::ATTRIBUTE_SCHEMA);

        $this->assertFilterError(
            'filters',
            'Esta categoría solo admite estos filtros: genres.',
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
        $this->categoryWithSchema('peliculas', TmdbMovieProvider::ATTRIBUTE_SCHEMA);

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
}

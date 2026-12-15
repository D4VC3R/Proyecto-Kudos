<?php

namespace Tests\Feature\Categories;

use App\Catalog\Providers\IgdbGameProvider;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * GET /api/categories/{slug}/filters: valores de los atributos filtrables, con su número de ítems visibles.
 */
class CategoryFiltersTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private function gamesCategory(): Category
    {
        $category = $this->createCategory('videojuegos', 'Videojuegos');
        $category->update(['attribute_schema' => IgdbGameProvider::ATTRIBUTE_SCHEMA]);

        return $category;
    }

    public function test_devuelve_los_valores_de_cada_atributo_por_numero_de_items(): void
    {
        $games = $this->gamesCategory();
        $this->createItem($games, ['attributes' => ['year' => 2020, 'genres' => ['Rol', 'Indie'], 'platforms' => ['PC'], 'developers' => ['Supergiant']]]);
        $this->createItem($games, ['attributes' => ['year' => 2015, 'genres' => ['Rol', 'Acción'], 'platforms' => ['PS4']]]);
        // Un valor repetido en el mismo ítem cuenta una vez, y los datos con otra forma no cuentan ni dan error.
        $this->createItem($games, ['attributes' => ['genres' => ['Indie', 'Indie', 7], 'platforms' => 'PC']]);
        $this->createItem($games);

        $this->getJson('/api/categories/videojuegos/filters')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['key' => 'genres', 'label' => 'Géneros', 'values' => [
                    ['value' => 'Indie', 'items_count' => 2],
                    ['value' => 'Rol', 'items_count' => 2],
                    ['value' => 'Acción', 'items_count' => 1],
                ]],
                ['key' => 'platforms', 'label' => 'Plataformas', 'values' => [
                    ['value' => 'PC', 'items_count' => 1],
                    ['value' => 'PS4', 'items_count' => 1],
                ]],
            ]]);
    }

    public function test_devuelve_los_valores_de_un_atributo_de_texto(): void
    {
        $places = $this->createCategory('destinos', 'Destinos');
        $places->update(['attribute_schema' => [
            ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
            ['key' => 'region', 'label' => 'Región', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
        ]]);
        $this->createItem($places, ['attributes' => ['country' => 'Portugal', 'region' => 'Alentejo']]);
        $this->createItem($places, ['attributes' => ['country' => 'España']]);
        $this->createItem($places, ['attributes' => ['country' => 'España']]);
        $this->createItem($places, ['attributes' => ['country' => ['Francia']]]);

        $this->getJson('/api/categories/destinos/filters')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['key' => 'country', 'label' => 'País', 'values' => [
                    ['value' => 'España', 'items_count' => 2],
                    ['value' => 'Portugal', 'items_count' => 1],
                ]],
            ]]);
    }

    public function test_solo_cuenta_los_items_visibles_de_la_categoria(): void
    {
        $games = $this->gamesCategory();
        $movies = $this->createCategory('peliculas', 'Películas');
        $this->createItem($games, ['attributes' => ['genres' => ['Rol']]]);
        $this->createItem($games, ['attributes' => ['genres' => ['Rol']], 'status' => Item::STATUS_INACTIVE]);
        $this->createItem($games, ['attributes' => ['genres' => ['Rol']]])->delete();
        $this->createItem($movies, ['attributes' => ['genres' => ['Rol']]]);

        $this->getJson('/api/categories/videojuegos/filters')
            ->assertOk()
            ->assertJsonPath('data.0.values', [['value' => 'Rol', 'items_count' => 1]]);
    }

    public function test_devuelve_como_mucho_cincuenta_valores_por_atributo(): void
    {
        $games = $this->gamesCategory();
        $genres = array_map(fn (int $n) => sprintf('Género %02d', $n), range(1, 55));
        $this->createItem($games, ['attributes' => ['genres' => $genres]]);
        $this->createItem($games, ['attributes' => ['genres' => ['Género 55']]]);

        $values = $this->getJson('/api/categories/videojuegos/filters')->assertOk()->json('data.0.values');

        $this->assertCount(50, $values);
        $this->assertSame(['value' => 'Género 55', 'items_count' => 2], $values[0]);
        $this->assertSame('Género 49', $values[49]['value']);
    }

    public function test_los_valores_se_cachean_hasta_que_caducan(): void
    {
        $games = $this->gamesCategory();
        $this->createItem($games, ['attributes' => ['genres' => ['Rol']]]);
        $count = fn () => $this->getJson('/api/categories/videojuegos/filters')->assertOk()->json('data.0.values.0.items_count');

        $this->assertSame(1, $count());

        $this->createItem($games, ['attributes' => ['genres' => ['Rol']]]);
        $this->assertSame(1, $count());

        $this->travel((int) config('discovery.filters.cache_minutes') + 1)->minutes();
        $this->assertSame(2, $count());
    }

    public function test_una_categoria_sin_atributos_filtrables_devuelve_una_lista_vacia(): void
    {
        $this->createCategory('musica', 'Música');

        $this->getJson('/api/categories/musica/filters')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_una_categoria_inactiva_o_inexistente_responde_404(): void
    {
        $this->gamesCategory()->update(['is_active' => false]);

        $this->getJson('/api/categories/videojuegos/filters')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/categories/no-existe/filters')->assertNotFound();
    }
}

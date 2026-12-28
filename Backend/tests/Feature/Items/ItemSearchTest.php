<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Búsqueda de ítems por nombre, por título original y por artista: /api/items, /api/admin/items y /api/votes/my-votes.
 */
class ItemSearchTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    public function test_la_busqueda_encuentra_por_nombre_parcial_sin_distinguir_mayusculas(): void
    {
        $category = $this->createCategory('videojuegos', 'Videojuegos');
        $this->createItem($category, ['name' => 'The Legend of Zelda']);
        $this->createItem($category, ['name' => 'Zelda: Tears of the Kingdom']);
        $this->createItem($category, ['name' => 'Elden Ring']);
        $this->createItem($category, ['name' => 'Zelda Inactiva', 'status' => Item::STATUS_INACTIVE]);

        $response = $this->getJson('/api/items?search=zELDa');

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            ['The Legend of Zelda', 'Zelda: Tears of the Kingdom'],
            $response->json('data.*.name')
        );

        $response = $this->getJson('/api/items?search=legend');

        $response->assertOk();
        $this->assertSame(['The Legend of Zelda'], $response->json('data.*.name'));
    }

    public function test_buscar_mat_sin_categoria_encuentra_matrix_y_los_items_de_otras_categorias(): void
    {
        $peliculas = $this->createCategory();
        $series = $this->createCategory('series', 'Series');
        $libros = $this->createCategory('libros', 'Libros');
        $this->createItem($peliculas, ['name' => 'Matrix']);
        $this->createItem($peliculas, ['name' => 'Titanic']);
        $this->createItem($series, ['name' => 'Matador']);
        $this->createItem($libros, ['name' => 'Matilda']);

        $response = $this->getJson('/api/items?search=mat&per_page=10');

        $response->assertOk();
        $data = collect($response->json('data'));
        $this->assertEqualsCanonicalizing(['Matrix', 'Matador', 'Matilda'], $data->pluck('name')->all());
        $this->assertEquals(
            ['Matrix' => 'peliculas', 'Matador' => 'series', 'Matilda' => 'libros'],
            $data->mapWithKeys(fn ($item) => [$item['name'] => $item['category']['slug']])->all()
        );
    }

    public function test_la_busqueda_encuentra_un_album_por_su_artista(): void
    {
        $music = $this->createCategory('musica', 'Música');
        $this->createItem($music, ['name' => 'La ley innata', 'attributes' => ['artist' => 'Extremoduro']]);
        $this->createItem($music, ['name' => 'Motomami', 'attributes' => ['artist' => 'Rosalía']]);

        $response = $this->getJson('/api/items?search=extremo&category_slug=musica')->assertOk();

        $this->assertSame(['La ley innata'], $response->json('data.*.name'));
    }

    public function test_la_busqueda_global_respeta_per_page(): void
    {
        $peliculas = $this->createCategory();
        $series = $this->createCategory('series', 'Series');
        $this->createItem($peliculas, ['name' => 'Matrix']);
        $this->createItem($series, ['name' => 'Matador']);
        $this->createItem($series, ['name' => 'Matilda']);

        $response = $this->getJson('/api/items?search=mat&per_page=2');

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        $response->assertJsonPath('meta.per_page', 2);
        $response->assertJsonPath('meta.has_more', true);
    }

    public function test_la_busqueda_global_carga_la_categoria_con_una_sola_consulta(): void
    {
        $this->createItem($this->createCategory(), ['name' => 'Matrix']);
        $this->createItem($this->createCategory('series', 'Series'), ['name' => 'Matador']);
        $this->createItem($this->createCategory('libros', 'Libros'), ['name' => 'Matilda']);

        $this->countQueries(fn () => $this->getJson('/api/items?search=mat&per_page=10')->assertOk()->assertJsonCount(3, 'data'));

        // La consulta de ítems lleva un exists sobre categories (visibilidad); aquí solo cuenta la carga de la relación.
        $categoryQueries = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains($q['query'], 'from "categories"') && ! str_contains($q['query'], 'from "items"'));
        $this->assertCount(1, $categoryQueries);
    }

    public function test_una_busqueda_de_un_caracter_da_422(): void
    {
        $this->createItem($this->createCategory(), ['name' => 'Matrix']);

        $response = $this->getJson('/api/items?search=m');

        $response->assertStatus(422);
        $response->assertJsonPath('error.code', 'validation_error');
        $response->assertJsonStructure(['error' => ['details' => ['search']]]);
    }

    /**
     * Los comodines de LIKE (%, _ y \) se tratan como texto literal. En /api/items "search" exige al menos 2 caracteres,
     * así que ahí se prueba con "0%" y "_1"; los comodines sueltos, en /api/admin/items, que no tiene mínimo.
     */
    #[TestWith(['/api/items', '0%', 'Descuento del 100%', 'Episodio 1000'])]
    #[TestWith(['/api/items', '_1', 'Pack_1', 'Pack 1'])]
    #[TestWith(['/api/admin/items', '%', 'Rebajas 100%', 'Matrix'])]
    #[TestWith(['/api/admin/items', '_', 'snake_case', 'Matrix'])]
    #[TestWith(['/api/admin/items', '\\', 'C:\\Juegos', 'Rebajas 100%'])]
    public function test_buscar_un_comodin_solo_devuelve_los_items_que_lo_contienen(string $uri, string $search, string $found, string $other): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $this->createItem($category, ['name' => $found]);
        $this->createItem($category, ['name' => $other]);

        $response = $this->getJson($uri.'?'.http_build_query(['search' => $search]))->assertOk();

        $this->assertSame([$found], $response->json('data.*.name'));
    }

    public function test_la_busqueda_por_original_title_respeta_el_filtro_de_categoria(): void
    {
        $peliculas = $this->createCategory();
        $series = $this->createCategory('series', 'Series');
        $this->createItem($peliculas, ['name' => 'El caballero oscuro', 'original_title' => 'The Dark Knight']);
        $this->createItem($series, ['name' => 'Serie oscura', 'original_title' => 'Dark']);

        $response = $this->getJson('/api/items?search=dark&category_slug=peliculas');

        $response->assertOk();
        $this->assertSame(['El caballero oscuro'], $response->json('data.*.name'));
    }

    public function test_la_busqueda_publica_encuentra_por_original_title_solo_items_activos(): void
    {
        $peliculas = $this->createCategory();
        $this->createItem($peliculas, ['name' => 'El caballero oscuro', 'original_title' => 'The Dark Knight']);
        $this->createItem($peliculas, ['name' => 'Matrix']);
        $this->createItem($peliculas, ['name' => 'Inactiva', 'original_title' => 'Dark Inactive', 'status' => Item::STATUS_INACTIVE]);

        $response = $this->getJson('/api/items?search=dark');

        $response->assertOk();
        $this->assertSame(['El caballero oscuro'], $response->json('data.*.name'));
    }

    public function test_la_busqueda_del_admin_encuentra_por_original_title(): void
    {
        $this->actingAsAdmin();
        $peliculas = $this->createCategory();
        $this->createItem($peliculas, ['name' => 'El caballero oscuro', 'original_title' => 'The Dark Knight']);
        $this->createItem($peliculas, ['name' => 'Matrix']);

        $response = $this->getJson('/api/admin/items?search=dark');

        $response->assertOk();
        $this->assertSame(['El caballero oscuro'], $response->json('data.*.name'));
    }

    public function test_mis_votos_se_filtran_por_original_title(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();
        $oscuro = $this->createItem($peliculas, ['name' => 'El caballero oscuro', 'original_title' => 'The Dark Knight']);
        $matrix = $this->createItem($peliculas, ['name' => 'Matrix']);

        foreach ([$oscuro, $matrix] as $item) {
            Vote::factory()->byUser($user)->forItem($item)->create();
        }

        $response = $this->getJson('/api/votes/my-votes?search=dark');

        $response->assertOk();
        $this->assertSame(['El caballero oscuro'], $response->json('data.*.item.name'));
    }
}

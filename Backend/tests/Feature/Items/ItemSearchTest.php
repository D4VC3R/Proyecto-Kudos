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
 * Búsqueda de ítems por nombre y por título original: /api/items, /api/admin/items y /api/votes/my-votes.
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
     * Los comodines de LIKE (%, _ y \) no hacen de comodín: junto a letras o números son un signo más, que se ignora,
     * y solos se buscan tal cual. Un comodín suelto solo cabe en /api/admin/items, que no tiene mínimo de caracteres.
     */
    #[TestWith(['/api/items', '1%0', 'Descuento del 1%0', 'Episodio 1990'])]
    #[TestWith(['/api/items', 'Pack_1', 'Pack 1', 'Packs 21'])]
    #[TestWith(['/api/items', '%%', 'Rebajas 100%%', 'Matrix'])]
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

    /**
     * Crea los ítems en orden inverso al esperado y con más popularidad cuanto más atrás: si el orden es el esperado,
     * no viene ni de la popularidad ni de la fecha.
     *
     * @param  list<string>  $names
     */
    private function createCatalog(array $names): void
    {
        $category = $this->createCategory();
        foreach (array_reverse($names, true) as $position => $name) {
            $this->createItem($category, ['name' => $name, 'popularity' => $position]);
        }
    }

    /** @param  list<string>  $expected */
    private function assertFinds(string $search, array $expected): void
    {
        $response = $this->getJson('/api/items?'.http_build_query(['search' => $search]))->assertOk();

        $this->assertSame($expected, $response->json('data.*.name'), "Al buscar «{$search}».");
    }

    public function test_ordena_por_exactitud(): void
    {
        $this->createCatalog([
            'Invasión', 'Invasión extraterrestre', 'Invasión a la Tierra', 'Shin Chan: La invasión', 'Postinvasión', 'Invasin', 'La evasión', 'Matrix',
        ]);

        $order = ['Invasión', 'Invasión a la Tierra', 'Invasión extraterrestre', 'Shin Chan: La invasión', 'Postinvasión', 'Invasin'];
        $this->assertFinds('invasion', $order);
        $this->assertFinds('INVASIÓN', $order);
        $this->assertFinds('invas', ['Invasin', 'Invasión a la Tierra', 'Invasión extraterrestre', 'Invasión', 'Shin Chan: La invasión', 'Postinvasión']);
        $this->assertFinds('invacion', ['Shin Chan: La invasión', 'Invasión a la Tierra', 'Invasión extraterrestre', 'Invasión']);
    }

    public function test_las_palabras_pueden_ir_en_otro_orden_o_faltar(): void
    {
        $this->createCatalog(['Shin Chan: La invasión', 'La casa de papel', 'Toy Story', 'Love Story', 'Star Trek']);

        $this->assertFinds('invasion shin chan', ['Shin Chan: La invasión']);
        $this->assertFinds('la invasión de Shin-Chan', ['Shin Chan: La invasión']);
        $this->assertFinds('casa papel', ['La casa de papel']);
        $this->assertFinds('la casa del papel', ['La casa de papel']);
        // Una palabra en común no basta
        $this->assertFinds('toy story', ['Toy Story']);
        $this->assertFinds('star wars', []);
    }

    #[TestWith(['spiderman', 'Spider-Man'])]
    #[TestWith(['spider man', 'Spider-Man'])]
    #[TestWith(['oceans eleven', 'Ocean’s Eleven'])]
    #[TestWith(['12 hombres sin piedad', 'Doce hombres sin piedad'])]
    #[TestWith(['doce hombres sin piedad', '12 hombres sin piedad'])]
    #[TestWith(['twelve monkeys', '12 Monkeys'])]
    #[TestWith(['rocky 2', 'Rocky II'])]
    #[TestWith(['rocky ii', 'Rocky 2'])]
    #[TestWith(['hary poter', 'Harry Potter y la piedra filosofal'])]
    #[TestWith(['interestelar', 'Interstellar'])]
    #[TestWith(['avater', 'Avatar'])]
    #[TestWith(['nauto', 'Naruto'])]
    #[TestWith(['千尋', '千と千尋の神隠し'])]
    public function test_encuentra_el_titulo_escrito_de_otra_forma(string $search, string $title): void
    {
        $this->createCatalog([$title, 'Sin piedad', 'Matrix', '2001: Una odisea del espacio']);

        $this->assertFinds($search, [$title]);
    }

    public function test_un_numero_en_letras_no_encuentra_las_cifras_de_otro(): void
    {
        $this->createCatalog(['Los dos papas', 'Toy Story 2', '2001: Una odisea del espacio']);

        $this->assertFinds('dos', ['Toy Story 2', 'Los dos papas']);
    }

    public function test_a_igual_exactitud_manda_la_popularidad_y_las_paginas_no_repiten(): void
    {
        $category = $this->createCategory();
        foreach (range(1, 5) as $popularity) {
            $this->createItem($category, ['name' => "Zelda parte {$popularity}", 'popularity' => $popularity]);
        }
        $this->createItem($category, ['name' => 'Zelda parte 6', 'popularity' => 5]);

        $names = [];
        foreach (range(1, 3) as $page) {
            array_push($names, ...$this->getJson("/api/items?search=zelda&per_page=2&page={$page}")->assertOk()->json('data.*.name'));
        }

        $this->assertEqualsCanonicalizing(['Zelda parte 5', 'Zelda parte 6'], array_slice($names, 0, 2));
        $this->assertSame(['Zelda parte 4', 'Zelda parte 3', 'Zelda parte 2', 'Zelda parte 1'], array_slice($names, 2));
    }

    #[TestWith(['/api/items?search=dark&sort_by=name&sort_order=asc'])]
    #[TestWith(['/api/admin/items?search=dark&sort_by=name&sort_direction=asc'])]
    public function test_con_un_orden_elegido_no_ordena_por_exactitud(string $uri): void
    {
        $this->actingAsAdmin();
        $this->createCatalog(['Dark', 'After Dark']);

        $this->assertSame(['After Dark', 'Dark'], $this->getJson($uri)->assertOk()->json('data.*.name'));
    }

    public function test_el_admin_y_mis_votos_ordenan_por_exactitud(): void
    {
        $admin = $this->actingAsAdmin();
        $this->createCatalog(['Dark', 'Darkman', 'After Dark']);
        Item::query()->orderBy('popularity')->get()->each(fn (Item $item) => Vote::factory()->byUser($admin)->forItem($item)->create());

        $this->assertSame(['Dark', 'Darkman', 'After Dark'], $this->getJson('/api/admin/items?search=dark')->assertOk()->json('data.*.name'));
        $this->assertSame(['Dark', 'Darkman', 'After Dark'], $this->getJson('/api/votes/my-votes?search=dark')->assertOk()->json('data.*.item.name'));
    }

    public function test_al_cambiar_el_titulo_se_busca_por_el_nuevo(): void
    {
        $item = $this->createItem($this->createCategory(), ['name' => 'Matrix']);
        $item->update(['name' => 'Origen']);

        $this->assertFinds('origen', ['Origen']);
        $this->assertFinds('matrix', []);
    }

    public function test_rellena_los_titulos_que_no_tienen_texto_de_busqueda(): void
    {
        $this->createCatalog(['Amélie', 'Matrix']);
        DB::table('items')->update(['search_text' => null]);
        $this->assertFinds('amelie', []);

        // Lo que hace un refresco del catálogo con un ítem que escribió la versión anterior
        Item::query()->firstWhere('name', 'Matrix')->save();
        $this->assertFinds('matrix', ['Matrix']);

        Item::fillMissingSearchText();
        $this->assertFinds('amelie', ['Amélie']);
    }
}

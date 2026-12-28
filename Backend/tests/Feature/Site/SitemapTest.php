<?php

namespace Tests\Feature\Site;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesPeople;
use Tests\TestCase;

/**
 * Sitemap público para los buscadores: GET /api/sitemap.xml.
 */
class SitemapTest extends TestCase
{
    use CountsQueries, CreatesItems, CreatesPeople, RefreshDatabase;

    private const BASE = 'https://kudos.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => self::BASE]);
    }

    /**
     * Las <loc> del sitemap, tras comprobar que es un XML válido.
     *
     * @return array<int, string>
     */
    private function locs(string $query = ''): array
    {
        $document = simplexml_load_string($this->get("/api/sitemap.xml{$query}")->assertOk()->getContent());
        $this->assertNotFalse($document, 'El sitemap no es un XML válido');

        return array_map('strval', $document->xpath('//*[local-name()="loc"]'));
    }

    /**
     * Ficha visible con los votos justos para entrar en el sitemap.
     */
    private function indexableItem(Category $category, array $attrs = []): Item
    {
        return $this->createItem($category, ['vote_count' => (int) config('seo.index.min_votes'), ...$attrs]);
    }

    public function test_devuelve_xml_con_portada_categorias_fichas_listas_y_perfiles_publicos(): void
    {
        $category = $this->createCategory();
        $item = $this->indexableItem($category, ['name' => 'Alien']);
        $list = UserList::factory()->editorial()->create(['title' => 'Mi selección']);
        User::factory()->publicProfile()->create(['username' => 'ana_99']);

        $response = $this->get('/api/sitemap.xml')->assertOk();

        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $this->assertEqualsCanonicalizing([
            self::BASE.'/',
            self::BASE.'/como-funciona',
            self::BASE.'/peliculas',
            self::BASE.'/peliculas/item/'.$item->id,
            self::BASE.'/listas/mi-seleccion',
            self::BASE.'/u/ana_99',
        ], $this->locs());
        $this->assertStringContainsString($item->updated_at->toAtomString(), $response->getContent());
        $this->assertSame('mi-seleccion', $list->slug);
    }

    public function test_excluye_fichas_inactivas_y_de_categorias_inactivas(): void
    {
        $category = $this->createCategory();
        $inactiveCategory = $this->createCategory('ocultas', 'Ocultas', ['is_active' => false]);
        $visible = $this->indexableItem($category, ['name' => 'Visible']);
        $inactive = $this->indexableItem($category, ['name' => 'Inactiva', 'status' => Item::STATUS_INACTIVE]);
        $hidden = $this->indexableItem($inactiveCategory, ['name' => 'En categoría oculta']);

        $locs = $this->locs();

        $this->assertContains(self::BASE.'/peliculas/item/'.$visible->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$inactive->id, $locs);
        $this->assertNotContains(self::BASE.'/ocultas/item/'.$hidden->id, $locs);
        $this->assertNotContains(self::BASE.'/ocultas', $locs);
    }

    public function test_solo_incluye_fichas_que_llegan_al_minimo_de_votos_de_la_configuracion(): void
    {
        config(['seo.index.min_votes' => 5]);
        $category = $this->createCategory();
        $five = $this->createItem($category, ['name' => 'Cinco votos', 'vote_count' => 5]);
        $four = $this->createItem($category, ['name' => 'Cuatro votos', 'vote_count' => 4]);
        $noVotes = $this->createItem($category, ['name' => 'Sin votos']);

        $locs = $this->locs();

        $this->assertContains(self::BASE.'/peliculas/item/'.$five->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$four->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$noVotes->id, $locs);
    }

    public function test_las_fichas_sin_votos_no_cuentan_para_el_indice(): void
    {
        config(['seo.sitemap.max_urls' => 4]);
        $category = $this->createCategory();
        // Portada + «Cómo funciona» + categoría + 1 ficha con votos = 4 URL: cabe en un archivo aunque haya más fichas visibles.
        $this->indexableItem($category, ['name' => 'Con votos']);
        foreach (range(1, 3) as $i) {
            $this->createItem($category, ['name' => "Sin votos $i"]);
        }

        $this->assertStringContainsString('<urlset', $this->get('/api/sitemap.xml')->getContent());
        $this->assertCount(4, $this->locs());
        $this->get('/api/sitemap.xml?page=2')->assertNotFound();
    }

    public function test_excluye_listas_privadas_no_listadas_y_ocultadas(): void
    {
        $public = UserList::factory()->public()->create(['title' => 'Pública']);
        UserList::factory()->create(['title' => 'Privada', 'visibility' => UserList::VISIBILITY_PRIVATE]);
        UserList::factory()->create(['title' => 'No listada', 'visibility' => UserList::VISIBILITY_UNLISTED]);
        UserList::factory()->public()->create(['title' => 'Ocultada', 'hidden_by_moderation_at' => now()]);

        $locs = $this->locs();

        $this->assertContains(self::BASE.'/listas/'.$public->slug, $locs);
        $this->assertNotContains(self::BASE.'/listas/privada', $locs);
        $this->assertNotContains(self::BASE.'/listas/no-listada', $locs);
        $this->assertNotContains(self::BASE.'/listas/ocultada', $locs);
    }

    public function test_excluye_perfiles_privados(): void
    {
        User::factory()->publicProfile()->create(['username' => 'visible_1']);
        User::factory()->create(['username' => 'privado_1']);

        $locs = $this->locs();

        $this->assertContains(self::BASE.'/u/visible_1', $locs);
        $this->assertNotContains(self::BASE.'/u/privado_1', $locs);
        $this->assertCount(3, $locs, 'Solo la portada, «Cómo funciona» y el perfil público');
    }

    public function test_solo_incluye_personas_con_ficha_y_biografia(): void
    {
        $category = $this->createCategory();
        $items = [$this->createItem($category, ['name' => 'Uno']), $this->createItem($category, ['name' => 'Dos'])];
        $this->createPerson(1, $items, ['slug' => 'con-biografia', 'biography' => 'Actriz.']);
        $this->createPerson(2, $items, ['slug' => 'sin-biografia']);
        $this->createPerson(3, [$items[0]], ['slug' => 'un-solo-titulo', 'biography' => 'Actor.']);

        // Los títulos no tienen votos: solo salen la portada, «Cómo funciona», la categoría y la persona
        $this->assertEqualsCanonicalizing(
            [self::BASE.'/', self::BASE.'/como-funciona', self::BASE.'/peliculas', self::BASE.'/persona/con-biografia'],
            $this->locs()
        );
    }

    public function test_no_hace_consultas_por_cada_url(): void
    {
        $category = $this->createCategory();
        $request = fn () => $this->get('/api/sitemap.xml')->assertOk();

        foreach (range(1, 2) as $i) {
            $this->indexableItem($category, ['name' => "Ficha $i"]);
            UserList::factory()->editorial()->create(['title' => "Lista $i"]);
        }
        $few = $this->countColdQueries($request);

        foreach (range(3, 8) as $i) {
            $this->indexableItem($category, ['name' => "Ficha $i"]);
            UserList::factory()->editorial()->create(['title' => "Lista $i"]);
        }
        $many = $this->countColdQueries($request);

        $this->assertSame($few, $many);
    }

    public function test_guarda_el_xml_en_cache(): void
    {
        $category = $this->createCategory();
        $this->indexableItem($category, ['name' => 'Primera']);
        $this->get('/api/sitemap.xml')->assertOk();

        $later = $this->indexableItem($category, ['name' => 'Posterior']);
        $url = self::BASE.'/peliculas/item/'.$later->id;

        $this->assertNotContains($url, $this->locs());

        Cache::flush();

        $this->assertContains($url, $this->locs());
    }

    public function test_con_mas_urls_que_el_maximo_devuelve_un_indice_por_paginas(): void
    {
        config(['seo.sitemap.max_urls' => 3]);
        $category = $this->createCategory();
        // Portada + «Cómo funciona» + categoría + 3 fichas = 6 URL
        foreach (range(1, 3) as $i) {
            $this->indexableItem($category, ['name' => "Ficha $i"]);
        }

        $this->assertStringContainsString('<sitemapindex', $this->get('/api/sitemap.xml')->getContent());
        $this->assertSame(
            [self::BASE.'/sitemap.xml?page=1', self::BASE.'/sitemap.xml?page=2'],
            $this->locs()
        );

        $this->assertCount(3, $this->locs('?page=1'));
        $this->assertCount(3, $this->locs('?page=2'));
        $this->get('/api/sitemap.xml?page=3')->assertNotFound();
        $this->get('/api/sitemap.xml?page=abc')->assertNotFound();
    }
}

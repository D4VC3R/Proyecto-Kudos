<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Sitemap público para los buscadores: GET /api/sitemap.xml.
 */
class SitemapTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private const BASE = 'https://kudos.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => self::BASE]);
    }

    /**
     * Las <loc> del XML devuelto, tras comprobar que es un XML válido.
     *
     * @return array<int, string>
     */
    private function locs(string $xml): array
    {
        $document = simplexml_load_string($xml);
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

    private function publicProfile(string $username): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->forceFill(['username' => $username])->save();
        $user->profile->update(['is_public' => true]);

        return $user;
    }

    public function test_devuelve_xml_con_portada_categorias_fichas_listas_y_perfiles_publicos(): void
    {
        $category = $this->createCategory();
        $item = $this->indexableItem($category, ['name' => 'Alien']);
        $list = UserList::factory()->editorial()->create(['title' => 'Mi selección']);
        $this->publicProfile('ana_99');

        $response = $this->get('/api/sitemap.xml')->assertOk();

        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));
        $locs = $this->locs($response->getContent());

        $this->assertEqualsCanonicalizing([
            self::BASE.'/',
            self::BASE.'/peliculas',
            self::BASE.'/peliculas/item/'.$item->id,
            self::BASE.'/listas/mi-seleccion',
            self::BASE.'/u/ana_99',
        ], $locs);
        $this->assertStringContainsString($item->updated_at->toAtomString(), $response->getContent());
        $this->assertSame('mi-seleccion', $list->slug);
    }

    public function test_excluye_fichas_inactivas_y_de_categorias_inactivas(): void
    {
        $category = $this->createCategory();
        $inactiveCategory = Category::factory()->create(['slug' => 'ocultas', 'name' => 'Ocultas', 'is_active' => false]);
        $visible = $this->indexableItem($category, ['name' => 'Visible']);
        $inactive = $this->indexableItem($category, ['name' => 'Inactiva', 'status' => Item::STATUS_INACTIVE]);
        $hidden = $this->indexableItem($inactiveCategory, ['name' => 'En categoría oculta']);

        $content = $this->get('/api/sitemap.xml')->assertOk()->getContent();
        $locs = $this->locs($content);

        $this->assertContains(self::BASE.'/peliculas/item/'.$visible->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$inactive->id, $locs);
        $this->assertNotContains(self::BASE.'/ocultas/item/'.$hidden->id, $locs);
        $this->assertNotContains(self::BASE.'/ocultas', $locs);
    }

    public function test_solo_incluye_fichas_que_llegan_al_minimo_de_votos(): void
    {
        $category = $this->createCategory();
        $min = (int) config('seo.index.min_votes');
        $below = $this->createItem($category, ['name' => 'Pocos votos', 'vote_count' => $min - 1]);
        $atThreshold = $this->createItem($category, ['name' => 'En el umbral', 'vote_count' => $min]);
        $noVotes = $this->createItem($category, ['name' => 'Sin votos']);

        $locs = $this->locs($this->get('/api/sitemap.xml')->assertOk()->getContent());

        $this->assertContains(self::BASE.'/peliculas/item/'.$atThreshold->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$below->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$noVotes->id, $locs);
    }

    public function test_el_minimo_de_votos_sale_de_la_configuracion(): void
    {
        config(['seo.index.min_votes' => 5]);
        $category = $this->createCategory();
        $four = $this->createItem($category, ['name' => 'Cuatro votos', 'vote_count' => 4]);
        $five = $this->createItem($category, ['name' => 'Cinco votos', 'vote_count' => 5]);

        $locs = $this->locs($this->get('/api/sitemap.xml')->assertOk()->getContent());

        $this->assertContains(self::BASE.'/peliculas/item/'.$five->id, $locs);
        $this->assertNotContains(self::BASE.'/peliculas/item/'.$four->id, $locs);
    }

    public function test_las_fichas_sin_votos_no_cuentan_para_el_indice(): void
    {
        config(['seo.sitemap.max_urls' => 3]);
        $category = $this->createCategory();
        // Portada + categoría + 1 ficha con votos = 3 URL: cabe en un archivo aunque haya más fichas visibles.
        $this->indexableItem($category, ['name' => 'Con votos']);
        foreach (range(1, 3) as $i) {
            $this->createItem($category, ['name' => "Sin votos $i"]);
        }

        $content = $this->get('/api/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<urlset', $content);
        $this->assertCount(3, $this->locs($content));
        $this->get('/api/sitemap.xml?page=2')->assertNotFound();
    }

    public function test_excluye_listas_privadas_no_listadas_y_ocultadas(): void
    {
        $public = UserList::factory()->create(['title' => 'Pública', 'visibility' => UserList::VISIBILITY_PUBLIC]);
        UserList::factory()->create(['title' => 'Privada', 'visibility' => UserList::VISIBILITY_PRIVATE]);
        UserList::factory()->create(['title' => 'No listada', 'visibility' => UserList::VISIBILITY_UNLISTED]);
        UserList::factory()->create([
            'title' => 'Ocultada',
            'visibility' => UserList::VISIBILITY_PUBLIC,
            'hidden_by_moderation_at' => now(),
        ]);

        $locs = $this->locs($this->get('/api/sitemap.xml')->assertOk()->getContent());

        $this->assertContains(self::BASE.'/listas/'.$public->slug, $locs);
        $this->assertNotContains(self::BASE.'/listas/privada', $locs);
        $this->assertNotContains(self::BASE.'/listas/no-listada', $locs);
        $this->assertNotContains(self::BASE.'/listas/ocultada', $locs);
    }

    public function test_excluye_perfiles_privados_y_sin_nombre_de_usuario(): void
    {
        $this->publicProfile('visible_1');

        $private = User::factory()->create();
        $private->forceFill(['username' => 'privado_1'])->save();
        $private->profile->update(['is_public' => false]);

        $noName = User::factory()->create();
        $noName->forceFill(['username' => null])->save();
        $noName->profile->update(['is_public' => true]);

        $locs = $this->locs($this->get('/api/sitemap.xml')->assertOk()->getContent());

        $this->assertContains(self::BASE.'/u/visible_1', $locs);
        $this->assertNotContains(self::BASE.'/u/privado_1', $locs);
        $this->assertCount(2, $locs, 'Solo la portada y el perfil público');
    }

    public function test_no_hace_consultas_por_cada_url(): void
    {
        $category = $this->createCategory();
        $countQueries = function () {
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/api/sitemap.xml')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        foreach (range(1, 2) as $i) {
            $this->indexableItem($category, ['name' => "Ficha $i"]);
            UserList::factory()->editorial()->create(['title' => "Lista $i"]);
        }
        $few = $countQueries();

        foreach (range(3, 8) as $i) {
            $this->indexableItem($category, ['name' => "Ficha $i"]);
            UserList::factory()->editorial()->create(['title' => "Lista $i"]);
        }
        $many = $countQueries();

        $this->assertSame($few, $many);
    }

    public function test_guarda_el_xml_en_cache(): void
    {
        $category = $this->createCategory();
        $this->indexableItem($category, ['name' => 'Primera']);
        $this->get('/api/sitemap.xml')->assertOk();

        $later = $this->indexableItem($category, ['name' => 'Posterior']);
        $url = self::BASE.'/peliculas/item/'.$later->id;

        $this->assertNotContains($url, $this->locs($this->get('/api/sitemap.xml')->getContent()));

        Cache::flush();

        $this->assertContains($url, $this->locs($this->get('/api/sitemap.xml')->getContent()));
    }

    public function test_con_mas_urls_que_el_maximo_devuelve_un_indice_por_paginas(): void
    {
        config(['seo.sitemap.max_urls' => 3]);
        $category = $this->createCategory();
        // Portada + categoría + 3 fichas = 5 URL
        foreach (range(1, 3) as $i) {
            $this->indexableItem($category, ['name' => "Ficha $i"]);
        }

        $index = $this->get('/api/sitemap.xml')->assertOk();
        $this->assertStringContainsString('<sitemapindex', $index->getContent());
        $this->assertSame(
            [self::BASE.'/sitemap.xml?page=1', self::BASE.'/sitemap.xml?page=2'],
            $this->locs($index->getContent())
        );

        $this->assertCount(3, $this->locs($this->get('/api/sitemap.xml?page=1')->assertOk()->getContent()));
        $this->assertCount(2, $this->locs($this->get('/api/sitemap.xml?page=2')->assertOk()->getContent()));
        $this->get('/api/sitemap.xml?page=3')->assertNotFound();
        $this->get('/api/sitemap.xml?page=abc')->assertNotFound();
    }
}

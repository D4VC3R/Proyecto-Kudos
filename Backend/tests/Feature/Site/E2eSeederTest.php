<?php

namespace Tests\Feature\Site;

use App\Models\Item;
use App\Models\User;
use Database\Seeders\E2eSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class E2eSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Http::fake();
        Cache::flush();
    }

    public function test_siembra_los_items_de_los_tests_e2e_activos_y_por_encima_del_umbral_de_calidad(): void
    {
        $this->seed(E2eSeeder::class);

        $threshold = (int) config('catalog.min_quality_for_discovery');
        $voteItem = Item::query()->with('category')->findOrFail(E2eSeeder::VOTE_ITEM_ID);
        $listItem = Item::query()->with('category')->findOrFail(E2eSeeder::LIST_ITEM_ID);

        $this->assertSame('series', $voteItem->category->slug);
        $this->assertSame('peliculas', $listItem->category->slug);
        foreach ([$voteItem, $listItem] as $item) {
            $this->assertSame(Item::STATUS_ACTIVE, $item->status);
            $this->assertGreaterThanOrEqual($threshold, $item->quality_score);
        }

        // El ítem de votar es el único de su categoría: la cola E2E es determinista.
        $this->assertSame(1, Item::query()->where('category_id', $voteItem->category_id)->count());
        // Solo la cuenta con correo y la administradora: los demás tests E2E registran la suya.
        $this->assertSame([E2eSeeder::EMAIL_USER['email'], null], User::query()->orderBy('email')->pluck('email')->all());
        $this->assertSame([E2eSeeder::ADMIN_USER['username']], User::role('admin')->pluck('username')->all());
        $this->assertTrue(Role::query()->where('name', 'user')->exists());
    }

    public function test_la_cola_de_votacion_de_series_ofrece_el_item_e2e(): void
    {
        $this->seed(E2eSeeder::class);
        $this->actingAsUser();

        $this->getJson('/api/categories/series/next-item')
            ->assertOk()
            ->assertJsonPath('data.id', E2eSeeder::VOTE_ITEM_ID)
            ->assertJsonPath('meta.remaining', 0);
    }

    public function test_cada_videojuego_e2e_sale_solo_con_su_genero(): void
    {
        $this->seed(E2eSeeder::class);

        foreach (['Rol' => E2eSeeder::FILTER_ITEM_ID, 'Estrategia' => E2eSeeder::OTHER_FILTER_ITEM_ID] as $genre => $id) {
            $this->getJson('/api/items?'.http_build_query(['category_slug' => 'videojuegos', 'filters' => ['genres' => $genre]]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $id);
        }
    }

    public function test_cada_videojuego_e2e_es_el_unico_similar_del_otro(): void
    {
        $this->seed(E2eSeeder::class);

        foreach ([E2eSeeder::FILTER_ITEM_ID => E2eSeeder::OTHER_FILTER_ITEM_ID, E2eSeeder::OTHER_FILTER_ITEM_ID => E2eSeeder::FILTER_ITEM_ID] as $id => $similarId) {
            $this->getJson("/api/items/{$id}/similar")
                ->assertOk()
                ->assertJsonPath('data.*.id', [$similarId]);
        }
    }

    public function test_la_pelicula_e2e_esta_ambientada_en_el_destino(): void
    {
        $this->seed(E2eSeeder::class);

        $this->getJson('/api/items/'.E2eSeeder::LIST_ITEM_ID.'/relations')
            ->assertOk()
            ->assertJsonPath('data.set_in.*.id', [E2eSeeder::PLACE_ITEM_ID]);
    }

    public function test_no_se_ejecuta_en_produccion(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->seed(E2eSeeder::class);
            $this->fail('E2eSeeder debería negarse a ejecutarse en producción.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('producción', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertDatabaseCount('items', 0);
        $this->assertDatabaseCount('categories', 0);
    }
}

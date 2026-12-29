<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class NextCategoryItemTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    public function test_la_cola_no_devuelve_items_votados_ni_inactivos(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();
        $series = $this->createCategory('series', 'Series');

        $eligible = [
            $this->createItem($peliculas, ['name' => 'Elegible 1']),
            $this->createItem($peliculas, ['name' => 'Elegible 2']),
            $this->createItem($peliculas, ['name' => 'Elegible 3']),
        ];
        $voted = $this->createItem($peliculas, ['name' => 'Votado']);
        $this->createItem($peliculas, ['name' => 'Inactivo', 'status' => Item::STATUS_INACTIVE]);
        $this->createItem($series, ['name' => 'De otra categoría']);

        Vote::factory()->byUser($user)->forItem($voted)->rated(70)->create();

        $returnedIds = [];
        foreach (range(1, 3) as $attempt) {
            $response = $this->getJson('/api/categories/peliculas/next-item');
            $response->assertOk();
            $returnedIds[] = $response->json('data.id');

            if ($attempt === 1) {
                $response->assertJsonPath('meta.remaining', 2);
            }

            $this->postJson('/api/votes', ['item_id' => $response->json('data.id'), 'type' => 'want'])->assertCreated();
        }

        $this->assertEqualsCanonicalizing(array_column($eligible, 'id'), $returnedIds);
    }

    public function test_la_cola_devuelve_204_cuando_no_quedan_items_por_votar(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();

        $eligible = $this->createItem($peliculas, ['name' => 'Elegible']);
        $voted = $this->createItem($peliculas, ['name' => 'Votado']);
        $this->createItem($peliculas, ['name' => 'Inactivo', 'status' => Item::STATUS_INACTIVE]);

        Vote::factory()->byUser($user)->forItem($voted)->rated(70)->create();

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('data.id', $eligible->id)
            ->assertJsonPath('meta.remaining', 0)
            ->assertJsonPath('meta.remaining_total', 1);

        $this->postJson('/api/votes', ['item_id' => $eligible->id, 'type' => 'vote', 'rating' => 70])
            ->assertCreated();

        $this->getJson('/api/categories/peliculas/next-item')->assertNoContent();
    }

    public function test_la_cola_repite_el_item_servido_mientras_no_se_vote(): void
    {
        [$servedId, $otherId] = $this->cachedQueue();

        $this->postJson('/api/votes', ['item_id' => $otherId, 'type' => 'want'])->assertCreated();

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('data.id', $servedId)
            ->assertJsonPath('meta.remaining', 0);
    }

    #[TestWith([['type' => 'vote', 'rating' => 70]])]
    #[TestWith([['type' => 'not_interested']])]
    #[TestWith([['type' => 'want']])]
    public function test_la_cola_no_ofrece_un_item_del_lote_votado_desde_la_ficha(array $payload): void
    {
        [$votedId, $otherId] = $this->cachedQueue();

        $this->postJson('/api/votes', ['item_id' => $votedId, ...$payload])->assertCreated();

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('data.id', $otherId)
            ->assertJsonPath('meta.remaining', 0);
    }

    public function test_la_cola_no_ofrece_un_item_del_lote_que_pasa_a_inactivo(): void
    {
        [$changedId, $otherId] = $this->cachedQueue();

        Item::findOrFail($changedId)->update(['status' => Item::STATUS_INACTIVE]);

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('data.id', $otherId)
            ->assertJsonPath('meta.remaining', 0);
    }

    public function test_la_cola_no_ofrece_un_item_del_lote_que_pasa_a_ficha_pobre(): void
    {
        [$changedId, $otherId] = $this->cachedQueue();

        $item = Item::findOrFail($changedId);
        $item->update(['images' => [], 'description' => 'Item importado.']);

        $this->assertLessThan((int) config('catalog.min_quality_for_discovery'), $item->fresh()->quality_score);

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('data.id', $otherId)
            ->assertJsonPath('meta.remaining', 0);
    }

    public function test_el_lote_ponderado_no_incluye_votados_inactivos_ni_de_baja_calidad(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();
        $series = $this->createCategory('series', 'Series');

        $eligible = [
            $this->createItem($peliculas, ['name' => 'Elegible 1', 'popularity' => 10]),
            $this->createItem($peliculas, ['name' => 'Elegible 2', 'popularity' => 20]),
            $this->createItem($peliculas, ['name' => 'Elegible 3', 'popularity' => 30]),
        ];

        // Todos con popularidad alta: quedarían arriba del lote si se colaran
        $voted = $this->createItem($peliculas, ['name' => 'Votado', 'popularity' => 1000]);
        $wanted = $this->createItem($peliculas, ['name' => 'Quiero verlo', 'popularity' => 1000]);
        $notInterested = $this->createItem($peliculas, ['name' => 'No me interesa', 'popularity' => 1000]);
        $this->createItem($peliculas, ['name' => 'Inactivo', 'popularity' => 1000, 'status' => Item::STATUS_INACTIVE]);
        $poor = $this->createItem($peliculas, ['name' => 'Ficha pobre', 'popularity' => 1000, 'images' => [], 'description' => 'Item importado.']);
        $this->createItem($peliculas, ['name' => 'Borrado', 'popularity' => 1000])->delete();
        $this->createItem($series, ['name' => 'De otra categoría', 'popularity' => 1000]);

        Vote::factory()->byUser($user)->forItem($voted)->rated(70)->create();
        Vote::factory()->byUser($user)->forItem($wanted)->want()->create();
        Vote::factory()->byUser($user)->forItem($notInterested)->notInterested()->create();
        $this->assertLessThan((int) config('catalog.min_quality_for_discovery'), $poor->fresh()->quality_score);

        $this->assertEqualsCanonicalizing(array_column($eligible, 'id'), $this->batchOrder($user, $peliculas));
    }

    public function test_con_semilla_fija_el_orden_favorece_la_popularidad(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();

        $ids = [];
        foreach (range(1, 20) as $n) {
            // Misma fecha antigua (recencia 0) y calidad por defecto: solo cambia la popularidad
            $ids[$n] = $this->createItem($peliculas, [
                'name' => "Película {$n}",
                'popularity' => $n * 10,
                'released_at' => '2000-01-01',
            ])->id;
        }

        $batch = $this->seededBatchOrder(42, $user, $peliculas);

        $this->assertCount(20, $batch);

        $position = fn (int $n) => array_search($ids[$n], $batch, true);
        $topAverage = array_sum(array_map($position, range(16, 20))) / 5;
        $bottomAverage = array_sum(array_map($position, range(1, 5))) / 5;

        $this->assertLessThan($bottomAverage, $topAverage);
        $this->assertLessThan($position(1), $position(20));
    }

    public function test_con_la_misma_semilla_el_lote_sale_en_el_mismo_orden(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();

        foreach (range(1, 15) as $n) {
            $this->createItem($peliculas, ['name' => "Película {$n}", 'popularity' => $n * 7 % 11 + $n]);
        }

        $order = $this->seededBatchOrder(7, $user, $peliculas);
        Cache::flush();

        $this->assertCount(15, $order);
        $this->assertSame($order, $this->seededBatchOrder(7, $user, $peliculas));
    }

    public function test_sin_azar_un_estreno_reciente_va_antes_que_uno_antiguo_igual_de_popular(): void
    {
        config(['discovery.queue_weights.rand' => 0]);

        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();

        $antiguo = $this->createItem($peliculas, ['name' => 'Antigua', 'popularity' => 50, 'released_at' => '2000-01-01']);
        $reciente = $this->createItem($peliculas, ['name' => 'Estreno', 'popularity' => 50, 'released_at' => now()->subDays(10)->toDateString()]);

        $this->assertSame([$reciente->id, $antiguo->id], $this->batchOrder($user, $peliculas));
    }

    public function test_los_candidatos_son_los_mas_populares_mas_unos_al_azar(): void
    {
        config(['discovery.queue_candidates.popular' => 3, 'discovery.queue_candidates.random' => 1]);

        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();

        $ids = [];
        foreach (range(1, 6) as $n) {
            $ids[$n] = $this->createItem($peliculas, ['name' => "Película {$n}", 'popularity' => $n * 10])->id;
        }

        $batch = $this->batchOrder($user, $peliculas);

        $this->assertContains(count($batch), [3, 4]);
        $this->assertEmpty(array_diff([$ids[4], $ids[5], $ids[6]], $batch));
    }

    public function test_el_total_por_votar_es_el_real_aunque_supere_el_lote_y_sale_de_una_sola_consulta(): void
    {
        // Lote de 50 y, como mucho, 55 candidatos: los 60 superan los dos topes.
        config(['discovery.queue_candidates.popular' => 50, 'discovery.queue_candidates.random' => 5]);

        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();
        $series = $this->createCategory('series', 'Series');

        foreach (range(1, 60) as $n) {
            $this->createItem($peliculas, ['name' => "Elegible {$n}"]);
        }

        $voted = $this->createItem($peliculas, ['name' => 'Votado']);
        $this->createItem($peliculas, ['name' => 'Inactivo', 'status' => Item::STATUS_INACTIVE]);
        $this->createItem($peliculas, ['name' => 'Ficha pobre', 'images' => [], 'description' => 'Item importado.']);
        $this->createItem($peliculas, ['name' => 'Borrado'])->delete();
        $this->createItem($series, ['name' => 'De otra categoría']);

        Vote::factory()->byUser($user)->forItem($voted)->rated(70)->create();

        $this->countQueries(fn () => $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('meta.remaining_total', 60)
            ->assertJsonPath('meta.remaining', 49));

        $queries = collect(DB::getQueryLog())->pluck('query');
        $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, ' union ')));
        $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, '"popularity"')));
    }

    #[TestWith([['type' => 'vote', 'rating' => 80]])]
    #[TestWith([['type' => 'not_interested']])]
    public function test_el_total_por_votar_baja_en_uno_tras_un_voto(array $payload): void
    {
        $this->actingAsUser();
        $peliculas = $this->createCategory();
        $this->createItem($peliculas);
        $this->createItem($peliculas);

        $first = $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('meta.remaining_total', 2);

        $this->postJson('/api/votes', ['item_id' => $first->json('data.id'), ...$payload])->assertCreated();

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('meta.remaining_total', 1);
    }

    /**
     * Crea dos ítems elegibles, pide el siguiente y devuelve el lote de la caché (2 IDs, el servido primero).
     */
    private function cachedQueue(): array
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory();

        foreach (range(1, 2) as $n) {
            $this->createItem($peliculas, ['name' => "Elegible {$n}"]);
        }

        $this->getJson('/api/categories/peliculas/next-item')
            ->assertOk()
            ->assertJsonPath('meta.remaining', 1);

        $queue = Cache::get("next-item-queue:{$user->id}:{$peliculas->id}");
        $this->assertCount(2, $queue);

        return $queue;
    }

    /**
     * Pide el siguiente ítem y devuelve el lote que deja en la caché, en orden.
     */
    private function batchOrder(User $user, Category $category): array
    {
        $this->getJson("/api/categories/{$category->slug}/next-item")->assertOk();

        return Cache::get("next-item-queue:{$user->id}:{$category->id}");
    }

    /**
     * Hay que llamarla con los datos ya creados: Faker también consume mt_rand().
     */
    private function seededBatchOrder(int $seed, User $user, Category $category): array
    {
        // Si el recolector libera a mitad de la petición un Faker\Generator de otro test, su __destruct() llama a
        // mt_srand() sin semilla y la fija se pierde: se fuerza la recolección antes de sembrar.
        gc_collect_cycles();
        mt_srand($seed);
        $order = $this->batchOrder($user, $category);
        mt_srand();

        return $order;
    }
}

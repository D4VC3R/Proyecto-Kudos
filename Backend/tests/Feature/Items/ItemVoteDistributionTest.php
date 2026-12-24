<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class ItemVoteDistributionTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    /**
     * Votos de cada tramo de la ficha, del 0–9 al 90–100.
     *
     * @return list<int>
     */
    private function countsOf(Item $item): array
    {
        return array_column($this->getJson("/api/items/{$item->id}")->assertOk()->json('data.rating_distribution'), 'count');
    }

    /** @param  list<int>  $ratings */
    private function rateAs(Item $item, array $ratings): void
    {
        foreach ($ratings as $rating) {
            Vote::factory()->forItem($item)->rated($rating)->create();
        }
    }

    public function test_la_ficha_reparte_los_votos_en_diez_tramos(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category);
        $this->rateAs($item, [0, 9, 10, 19, 55, 89, 90, 99, 100]);
        $this->rateAs($this->createItem($category), [40]);

        $distribution = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data.rating_distribution');

        $this->assertSame([
            [0, 9, 2], [10, 19, 2], [20, 29, 0], [30, 39, 0], [40, 49, 0],
            [50, 59, 1], [60, 69, 0], [70, 79, 0], [80, 89, 1], [90, 100, 3],
        ], array_map(array_values(...), $distribution));
    }

    public function test_excluye_los_votos_sin_nota(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->rateAs($item, [80]);
        foreach ([Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED, Vote::TYPE_SKIP] as $type) {
            Vote::factory()->forItem($item)->unrated($type)->create();
        }

        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0, 1, 0], $this->countsOf($item));
    }

    public function test_el_reparto_se_calcula_con_una_sola_consulta_a_votes(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->rateAs($item, [80]);
        [$votesQueries, $total] = $this->queriesOfDetail($item);
        $this->assertSame(1, $votesQueries);

        $this->rateAs($item, [20, 20, 40, 40, 60, 60, 80, 100, 100]);
        [$votesQueries, $totalMany] = $this->queriesOfDetail($item);
        $this->assertSame(1, $votesQueries);
        $this->assertSame($total, $totalMany);
    }

    /**
     * Consultas a votes y consultas totales de GET /api/items/{id} como invitado.
     *
     * @return array{int, int}
     */
    private function queriesOfDetail(Item $item): array
    {
        $total = $this->countQueries(fn () => $this->getJson("/api/items/{$item->id}")->assertOk());
        $votes = array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'from "votes"'));

        return [count($votes), $total];
    }

    public function test_el_reparto_se_actualiza_al_votar(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->actingAsUser();

        $this->assertSame(array_fill(0, 10, 0), $this->countsOf($item));

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80])->assertCreated();

        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0, 1, 0], $this->countsOf($item));
    }
}

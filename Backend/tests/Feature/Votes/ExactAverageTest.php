<?php

namespace Tests\Feature\Votes;

use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Las medias se recalculan con AVG sobre los votos reales: los decimales no se truncan.
 */
class ExactAverageTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /**
     * Autentica un usuario nuevo y vota; devuelve el id del voto.
     */
    private function voteAsNewUser(string $itemId, int $rating): string
    {
        $this->actingAsUser();
        $response = $this->postJson('/api/votes', ['item_id' => $itemId, 'type' => 'vote', 'rating' => $rating]);
        $response->assertCreated();

        return $response->json('data.id');
    }

    public function test_votar_da_una_media_exacta(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->voteAsNewUser($item->id, 80);
        $this->voteAsNewUser($item->id, 75);

        $item = $item->fresh();
        $this->assertEquals(77.5, (float) $item->vote_avg);
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertDatabaseHas('votes', ['rating' => 75]);
    }

    public function test_cambiar_la_nota_la_guarda_y_recalcula_la_media(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->voteAsNewUser($item->id, 80);
        $voteId = $this->voteAsNewUser($item->id, 75);

        $response = $this->putJson("/api/votes/{$voteId}", ['rating' => 65]);

        $response->assertOk();
        $this->assertEquals(65, $response->json('data.rating'));
        $this->assertDatabaseHas('votes', ['id' => $voteId, 'rating' => 65]);

        $item = $item->fresh();
        $this->assertEquals(72.5, (float) $item->vote_avg);
        $this->assertSame(2, (int) $item->vote_count);
    }

    public function test_borrar_un_voto_recalcula_la_media_de_forma_exacta(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->voteAsNewUser($item->id, 75);
        $this->voteAsNewUser($item->id, 80);
        $voteId = $this->voteAsNewUser($item->id, 65);

        $item = $item->fresh();
        $this->assertEquals(73.3, (float) $item->vote_avg);
        $this->assertSame(3, (int) $item->vote_count);

        $this->deleteJson("/api/votes/{$voteId}")->assertOk();

        $item = $item->fresh();
        $this->assertEquals(77.5, (float) $item->vote_avg);
        $this->assertSame(2, (int) $item->vote_count);
    }

    public function test_la_media_se_recalcula_desde_los_votos_aunque_el_item_este_desfasado(): void
    {
        // Estadísticas desfasadas a propósito: no coinciden con los votos reales.
        $item = $this->createItem($this->createCategory(), ['vote_avg' => 30, 'vote_count' => 10]);

        $other = User::factory()->create();
        Vote::factory()->byUser($other)->forItem($item)->rated(90)->create();

        $this->voteAsNewUser($item->id, 65);

        $item = $item->fresh();
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertEquals(77.5, (float) $item->vote_avg);
    }
}

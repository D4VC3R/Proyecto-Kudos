<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class ItemDetailTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_el_detalle_incluye_el_voto_del_usuario_autenticado(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->actingAsUser();

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => 8])
            ->assertCreated()
            ->json('data.id');

        $response = $this->getJson("/api/items/{$item->id}");

        $response->assertOk()
            ->assertJsonPath('data.user_vote.id', $voteId)
            ->assertJsonPath('data.user_vote.type', 'vote');
        $this->assertEquals(8, $response->json('data.user_vote.score'));
        $this->assertNotNull($response->json('data.user_vote.voted_at'));
    }
}

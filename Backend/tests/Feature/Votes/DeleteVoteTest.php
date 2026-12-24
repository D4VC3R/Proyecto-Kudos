<?php

namespace Tests\Feature\Votes;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class DeleteVoteTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_borrar_un_voto_lo_elimina_y_recalcula_la_media(): void
    {
        $item = $this->createItem($this->createCategory());

        // Voto ajeno de 60 (la media y el contador se fijan a mano).
        $other = User::factory()->create();
        Vote::factory()->byUser($other)->forItem($item)->rated(60)->create();
        $item->update(['vote_count' => 1, 'vote_avg' => 60]);

        // Voto propio de 80 por HTTP: media 70, contador 2.
        $this->actingAsUser();
        $created = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);
        $created->assertCreated();
        $voteId = $created->json('data.id');

        $this->assertEquals(70, (float) $item->fresh()->vote_avg);
        $this->assertSame(2, (int) $item->fresh()->vote_count);

        $this->deleteJson("/api/votes/{$voteId}")
            ->assertOk()
            ->assertJsonPath('message', 'Voto eliminado correctamente.');

        $this->assertDatabaseMissing('votes', ['id' => $voteId]);

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(60, (float) $item->vote_avg);
    }

    public function test_borrar_el_unico_voto_deja_el_item_sin_votos(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->actingAsUser();
        $created = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80]);
        $created->assertCreated();
        $voteId = $created->json('data.id');

        $this->deleteJson("/api/votes/{$voteId}")->assertOk();

        $this->assertDatabaseMissing('votes', ['id' => $voteId]);

        $item = $item->fresh();
        $this->assertSame(0, (int) $item->vote_count);
        $this->assertEquals(0, (float) $item->vote_avg);
    }

    public function test_borrar_el_voto_de_un_item_borrado_funciona_y_el_voto_desaparece(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $vote = Vote::factory()->byUser($user)->forItem($item)->rated(80)->create();
        $item->delete();

        $this->deleteJson("/api/votes/{$vote->id}")->assertOk();

        $this->assertDatabaseMissing('votes', ['id' => $vote->id]);
        $this->assertSame(0, Item::withTrashed()->find($item->id)->vote_count);
    }
}

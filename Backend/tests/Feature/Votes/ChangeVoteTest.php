<?php

namespace Tests\Feature\Votes;

use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class ChangeVoteTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_no_se_puede_cambiar_el_voto_de_otro_usuario(): void
    {
        $item = $this->createItem($this->createCategory());
        $other = User::factory()->create();
        $vote = Vote::factory()->byUser($other)->forItem($item)->rated(6)->create();
        $item->update(['vote_count' => 1, 'vote_avg' => 6]);

        $this->actingAsUser();

        $this->putJson("/api/votes/{$vote->id}", ['score' => 2])->assertForbidden();

        $this->assertDatabaseHas('votes', ['id' => $vote->id, 'user_id' => $other->id, 'score' => 6]);
        $item = $item->fresh();
        $this->assertEquals(6.0, (float) $item->vote_avg);
        $this->assertSame(1, (int) $item->vote_count);
    }
}

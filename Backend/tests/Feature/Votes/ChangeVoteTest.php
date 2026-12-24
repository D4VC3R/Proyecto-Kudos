<?php

namespace Tests\Feature\Votes;

use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * PUT /api/votes/{id}: cambio de nota y transiciones entre tipos de voto.
 */
class ChangeVoteTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private const INVALID_CONVERSION = 'Una valoración no se puede convertir en "me interesa" ni en "no me interesa": bórrala y vuelve a crearla.';

    protected function setUp(): void
    {
        parent::setUp();

        // Congela el tiempo: el contador diario de kudos caduca con endOfDay().
        $this->travelTo(Carbon::parse('2026-01-15 12:00:00'));
    }

    /**
     * Ítem con un voto ajeno de 60 (contador 1, media 60) para comprobar el recálculo.
     */
    private function itemWithOtherVote(): Item
    {
        $item = $this->createItem($this->createCategory());
        $other = User::factory()->create();
        Vote::factory()->byUser($other)->forItem($item)->rated(60)->create();
        $item->update(['vote_count' => 1, 'vote_avg' => 60]);

        return $item;
    }

    /**
     * Ítem con medias falsas, para comprobar que no se recalculan.
     */
    private function itemWithFakeStats(): Item
    {
        return $this->createItem($this->createCategory(), ['vote_avg' => 70, 'vote_count' => 2]);
    }

    /**
     * Emite un voto del tipo indicado por HTTP y devuelve su id.
     */
    private function emit(Item $item, string $type, ?int $rating = null): string
    {
        return $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => $type, ...($rating === null ? [] : ['rating' => $rating])])
            ->assertCreated()
            ->json('data.id');
    }

    private function assertNoKudosTransactions(): void
    {
        $this->assertSame(0, KudosTransaction::count());
    }

    #[TestWith([Vote::TYPE_WANT])]
    #[TestWith([Vote::TYPE_NOT_INTERESTED])]
    #[TestWith([Vote::TYPE_SKIP], 'skip heredado')]
    public function test_un_voto_sin_nota_pasa_a_valoracion_recalcula_y_da_kudos(string $type): void
    {
        $reward = config('kudos.voting.reward');
        $item = $this->itemWithOtherVote();
        $user = $this->actingAsUser();
        $vote = Vote::factory()->byUser($user)->forItem($item)->unrated($type)->create();

        $this->putJson("/api/votes/{$vote->id}", ['type' => 'vote', 'rating' => 80])
            ->assertOk()
            ->assertJsonPath('message', 'Voto actualizado correctamente.')
            ->assertJsonPath('data.type', 'vote')
            ->assertJsonPath('data.rating', 80)
            ->assertJsonPath('meta.kudos_awarded', $reward)
            ->assertJsonPath('meta.total_kudos', $reward)
            ->assertJsonPath('meta.vote_type', 'vote');

        $this->assertDatabaseHas('votes', ['id' => $vote->id, 'type' => 'vote', 'rating' => 80]);

        $item = $item->fresh();
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertEquals(70, (float) $item->vote_avg);

        $this->assertDatabaseHas('kudos_transactions', [
            'user_id' => $user->id,
            'reason' => 'vote_first_time_item',
            'action_key' => "vote_first_time_item:{$user->id}:{$item->id}",
        ]);
    }

    public function test_los_kudos_de_valorar_se_dan_una_sola_vez(): void
    {
        $reward = config('kudos.voting.reward');
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $voteId = $this->emit($item, 'vote', 80);
        $this->assertSame($reward, (int) $user->fresh()->total_kudos);

        $this->deleteJson("/api/votes/{$voteId}")->assertOk();

        $wantId = $this->emit($item, 'want');

        $this->putJson("/api/votes/{$wantId}", ['type' => 'vote', 'rating' => 60])
            ->assertOk()
            ->assertJsonPath('meta.kudos_awarded', 0)
            ->assertJsonPath('meta.total_kudos', $reward);

        $this->assertSame($reward, (int) $user->fresh()->total_kudos);
        $this->assertSame(1, KudosTransaction::where('user_id', $user->id)
            ->where('action_key', "vote_first_time_item:{$user->id}:{$item->id}")
            ->count());
        $this->assertSame(1, KudosTransaction::where('user_id', $user->id)->count());
    }

    #[TestWith(['want', 'not_interested', 'Ítem marcado como "no me interesa".'])]
    #[TestWith(['not_interested', 'want', 'Ítem añadido a tu wishlist.'])]
    #[TestWith(['want', 'want', 'Ítem añadido a tu wishlist.'])]
    public function test_un_voto_sin_nota_pasa_a_otro_tipo_sin_nota_sin_efectos(string $from, string $to, string $message): void
    {
        $user = $this->actingAsUser();
        $item = $this->itemWithFakeStats();
        $voteId = $this->emit($item, $from);

        $this->putJson("/api/votes/{$voteId}", ['type' => $to])
            ->assertOk()
            ->assertJsonPath('message', $message)
            ->assertJsonPath('data.type', $to)
            ->assertJsonPath('data.rating', null)
            ->assertJsonPath('meta.kudos_awarded', 0)
            ->assertJsonPath('meta.vote_type', $to);

        $this->assertDatabaseHas('votes', ['id' => $voteId, 'type' => $to, 'rating' => null]);

        $item = $item->fresh();
        $this->assertEquals(70, (float) $item->vote_avg);
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertNoKudosTransactions();
        $this->assertSame(0, (int) $user->fresh()->total_kudos);
    }

    #[TestWith([['type' => 'skip'], 'not_interested'])]
    #[TestWith([[], 'not_interested'])]
    #[TestWith([['type' => 'want'], 'want'])]
    public function test_un_skip_heredado_se_normaliza_al_cambiar_de_tipo(array $payload, string $type): void
    {
        $user = $this->actingAsUser();
        $vote = Vote::factory()->byUser($user)->forItem($this->createItem($this->createCategory()))->unrated(Vote::TYPE_SKIP)->create();

        $this->putJson("/api/votes/{$vote->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.type', $type);

        $this->assertDatabaseHas('votes', ['id' => $vote->id, 'type' => $type]);
    }

    #[TestWith([['type' => 'want']])]
    #[TestWith([['type' => 'not_interested']])]
    #[TestWith([['type' => 'skip', 'rating' => 50]])]
    public function test_una_valoracion_no_puede_perder_la_nota(array $payload): void
    {
        $this->actingAsUser();
        $item = $this->itemWithOtherVote();
        $voteId = $this->emit($item, 'vote', 80);

        $this->putJson("/api/votes/{$voteId}", $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details.vote.0', self::INVALID_CONVERSION);

        $this->assertDatabaseHas('votes', ['id' => $voteId, 'type' => 'vote', 'rating' => 80]);

        $item = $item->fresh();
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertEquals(70, (float) $item->vote_avg);
    }

    public function test_una_valoracion_cambia_de_nota_sin_dar_kudos(): void
    {
        $reward = config('kudos.voting.reward');
        $user = $this->actingAsUser();
        $item = $this->itemWithOtherVote();
        $voteId = $this->emit($item, 'vote', 80);
        $this->assertSame($reward, (int) $user->fresh()->total_kudos);

        $this->putJson("/api/votes/{$voteId}", ['type' => 'vote', 'rating' => 40])
            ->assertOk()
            ->assertJsonPath('message', 'Voto actualizado correctamente.')
            ->assertJsonPath('data.rating', 40)
            ->assertJsonPath('meta.kudos_awarded', 0)
            ->assertJsonPath('meta.total_kudos', $reward)
            ->assertJsonPath('meta.vote_type', 'vote');

        $this->assertEquals(50, (float) $item->fresh()->vote_avg);
        $this->assertSame(2, (int) $item->fresh()->vote_count);

        // Sin type se mantiene el tipo vote.
        $this->putJson("/api/votes/{$voteId}", ['rating' => 50])
            ->assertOk()
            ->assertJsonPath('meta.kudos_awarded', 0);

        $this->assertDatabaseHas('votes', ['id' => $voteId, 'type' => 'vote', 'rating' => 50]);
        $this->assertEquals(55, (float) $item->fresh()->vote_avg);
        $this->assertSame($reward, (int) $user->fresh()->total_kudos);
        $this->assertSame(1, KudosTransaction::where('user_id', $user->id)->count());
    }

    #[TestWith([['type' => 'vote']], 'sin nota')]
    #[TestWith([['rating' => 80]], 'sin tipo')]
    public function test_valorar_un_want_exige_el_tipo_y_la_nota(array $payload): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $voteId = $this->emit($item, 'want');

        $this->putJson("/api/votes/{$voteId}", $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');

        $this->assertDatabaseHas('votes', ['id' => $voteId, 'type' => 'want', 'rating' => null]);
        $this->assertNoKudosTransactions();
        $this->assertSame(0, (int) $user->fresh()->total_kudos);
    }

    #[TestWith(['want', null, ['type' => 'vote', 'rating' => 80]])]
    #[TestWith(['vote', 60, ['rating' => 20]])]
    public function test_no_se_puede_cambiar_el_voto_de_otro_usuario(string $type, ?int $rating, array $payload): void
    {
        $item = $this->itemWithFakeStats();
        $other = User::factory()->create();
        $vote = Vote::factory()->byUser($other)->forItem($item)->create(['type' => $type, 'rating' => $rating]);

        $this->actingAsUser();

        $this->putJson("/api/votes/{$vote->id}", $payload)->assertForbidden();

        $this->assertDatabaseHas('votes', ['id' => $vote->id, 'user_id' => $other->id, 'type' => $type, 'rating' => $rating]);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'vote_avg' => 70, 'vote_count' => 2]);
        $this->assertNoKudosTransactions();
    }

    public function test_no_se_puede_valorar_un_want_de_un_item_borrado(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $voteId = $this->emit($item, 'want');

        $item->delete();

        $this->putJson("/api/votes/{$voteId}", ['type' => 'vote', 'rating' => 80])
            ->assertStatus(422);

        $this->assertDatabaseHas('votes', ['id' => $voteId, 'type' => 'want', 'rating' => null]);
        $this->assertNoKudosTransactions();
    }

    public function test_la_auditoria_de_kudos_queda_limpia_tras_las_transiciones(): void
    {
        $category = $this->createCategory();
        $itemA = $this->createItem($category);
        $itemB = $this->createItem($category);
        $itemC = $this->createItem($category);

        // Usuario 1: want -> vote, not_interested -> vote, want <-> not_interested, vote -> vote, vote -> want rechazado
        $this->actingAsUser();
        $voteA = $this->emit($itemA, 'want');
        $this->putJson("/api/votes/{$voteA}", ['type' => 'vote', 'rating' => 80])->assertOk();
        $this->putJson("/api/votes/{$voteA}", ['type' => 'vote', 'rating' => 30])->assertOk();
        $this->putJson("/api/votes/{$voteA}", ['type' => 'want'])->assertStatus(422);

        $voteB = $this->emit($itemB, 'not_interested');
        $this->putJson("/api/votes/{$voteB}", ['type' => 'want'])->assertOk();
        $this->putJson("/api/votes/{$voteB}", ['type' => 'not_interested'])->assertOk();
        $this->putJson("/api/votes/{$voteB}", ['type' => 'vote', 'rating' => 90])->assertOk();

        // Usuario 2: valora, borra y vuelve a valorar pasando por want
        $this->actingAsUser();
        $voteC = $this->emit($itemC, 'vote', 70);
        $this->deleteJson("/api/votes/{$voteC}")->assertOk();
        $voteC2 = $this->emit($itemC, 'want');
        $this->putJson("/api/votes/{$voteC2}", ['type' => 'vote', 'rating' => 60])->assertOk();

        $this->artisan('kudos:audit-consistency')
            ->expectsOutputToContain('Desajustes detectados: 0')
            ->assertSuccessful();
    }
}

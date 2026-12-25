<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class VoteKudosTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /**
     * Vota un ítem por HTTP con la nota indicada y devuelve la respuesta.
     */
    private function vote(Item $item, int $rating = 80)
    {
        return $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => $rating]);
    }

    /**
     * Fija una decisión de producto: las recompensas de config/kudos.php.
     * Si falla, cambiar estos valores tiene que ser deliberado, y este test se actualiza a la vez.
     */
    public function test_los_valores_de_las_recompensas_son_los_acordados(): void
    {
        // Recompensas bajas para no premiar el voto masivo.
        $this->assertSame(2, config('kudos.voting.reward'));
        $this->assertSame(60, config('kudos.voting.per_minute'));

        $this->assertSame(1000, config('kudos.rewards.proposal_accepted'));
        $this->assertSame(5, config('kudos.rewards.wishlist_rated'));
        $this->assertSame(50, config('kudos.rewards.first_rating_in_category'));
        $this->assertSame([10 => 50, 50 => 100, 100 => 200, 250 => 400, 500 => 800, 1000 => 1500], config('kudos.rewards.rating_milestones'));
        $this->assertSame(20, config('kudos.rewards.review'));
        $this->assertSame(200, config('kudos.rewards.first_import'));
        $this->assertSame(100, config('kudos.rewards.profile_completed'));
        $this->assertSame(['amount' => 50, 'min_items' => 5, 'max_lists' => 5], config('kudos.rewards.list_published'));
        $this->assertSame(5, config('kudos.rewards.list_liked'));
        $this->assertSame(25, config('kudos.rewards.connection'));
        $this->assertSame(10, config('kudos.rewards.daily_login_streak.1.base'));
        $this->assertSame(200, config('kudos.rewards.daily_login_streak.5.base'));
    }

    public function test_el_primer_voto_a_un_item_da_kudos(): void
    {
        $reward = config('kudos.voting.reward');
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $this->vote($item)
            ->assertCreated()
            ->assertJsonPath('meta.kudos_rewards.0', ['reason' => 'vote_first_time_item', 'label' => 'Título valorado', 'kudos_amount' => $reward]);

        $this->assertDatabaseHas('kudos_transactions', [
            'user_id' => $user->id,
            'reason' => 'vote_first_time_item',
            'action_key' => "vote_first_time_item:{$user->id}:{$item->id}",
            'reference_type' => Item::class,
            'reference_id' => $item->id,
            'kudos_amount' => $reward,
        ]);
    }

    public function test_repetir_el_voto_no_da_mas_kudos(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $first = $this->vote($item);
        $total = $first->assertCreated()->json('meta.total_kudos');
        $voteId = $first->json('data.id');

        // Voto duplicado: devuelve el existente y no da kudos.
        $this->vote($item)
            ->assertOk()
            ->assertJsonPath('meta.kudos_awarded', 0);

        // Borrar el voto y volver a votar: se crea otro voto, pero la action_key impide repetir los kudos.
        $this->deleteJson("/api/votes/{$voteId}")->assertOk();
        $this->vote($item)
            ->assertCreated()
            ->assertJsonPath('meta.kudos_awarded', 0);

        $this->assertSame($total, (int) $user->fresh()->total_kudos);
    }

    public function test_no_hay_tope_diario_y_la_decima_valoracion_alcanza_un_hito(): void
    {
        $this->actingAsUser();
        $category = $this->createCategory();
        $awarded = [];

        foreach (range(1, 21) as $i) {
            $awarded[$i] = $this->vote($this->createItem($category))->assertCreated()->json('meta.kudos_awarded');
        }

        // La 1.ª estrena categoría y la 10.ª alcanza un hito.
        $this->assertSame(array_replace(array_fill(1, 21, 2), [1 => 52, 10 => 52]), $awarded);
    }

    public function test_votar_y_cambiar_la_nota_comparten_un_limite_de_ritmo(): void
    {
        config(['kudos.voting.per_minute' => 2]);
        $this->actingAsUser();
        $category = $this->createCategory();

        $voteId = $this->vote($this->createItem($category))->assertCreated()->json('data.id');
        $this->putJson("/api/votes/{$voteId}", ['rating' => 60])->assertOk();
        $this->vote($this->createItem($category))
            ->assertTooManyRequests()
            ->assertJsonPath('error.message', 'Has votado demasiadas veces seguidas. Espera un minuto y vuelve a intentarlo.');

        $this->travel(61)->seconds();
        $this->vote($this->createItem($category))->assertCreated();
    }

    public function test_la_auditoria_de_kudos_no_detecta_desajustes_tras_votar(): void
    {
        $category = $this->createCategory();
        $items = [];
        foreach (range(1, 6) as $i) {
            $items[$i] = $this->createItem($category, ['name' => "Ítem {$i}"]);
        }

        $this->actingAsUser();

        // Tres votos, uno repetido, un «no me interesa», y borrar y volver a votar otro.
        foreach ([1, 2, 3] as $i) {
            $this->vote($items[$i])->assertCreated();
        }
        $this->vote($items[1], 30)->assertOk();
        $this->postJson('/api/votes', ['item_id' => $items[4]->id, 'type' => 'not_interested'])->assertCreated();

        $voteId = $this->vote($items[5])->assertCreated()->json('data.id');
        $this->deleteJson("/api/votes/{$voteId}")->assertOk();
        $this->vote($items[5])->assertCreated();

        // Otro usuario vota un ítem.
        $this->actingAsUser();
        $this->vote($items[6])->assertCreated();

        $this->artisan('kudos:audit-consistency')
            ->expectsOutputToContain('Desajustes detectados: 0')
            ->assertSuccessful();
    }

    public function test_la_auditoria_detecta_un_desajuste(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $this->vote($item)->assertCreated();

        // Control negativo: se rompe el total a propósito y la auditoría tiene que verlo (sin --fix).
        DB::table('users')->where('id', $user->id)->update(['total_kudos' => 999]);

        $this->artisan('kudos:audit-consistency')
            ->expectsOutputToContain('Desajustes detectados: 1')
            ->assertSuccessful();
    }
}

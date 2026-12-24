<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\KudosTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class VoteKudosTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Congela el tiempo: el contador diario de votos caduca con endOfDay() y no debe hacerlo a mitad de un bucle.
        $this->travelTo('2026-01-15 12:00:00');
    }

    /**
     * Vota un ítem por HTTP con la nota indicada y devuelve la respuesta.
     */
    private function vote(Item $item, int $score = 8)
    {
        return $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'score' => $score]);
    }

    /**
     * Fija una decisión de producto: las recompensas de config/kudos.php (voto, propuesta aceptada y rachas).
     * Si falla, cambiar estos valores tiene que ser deliberado, y este test se actualiza a la vez.
     */
    public function test_los_valores_de_recompensa_por_voto_son_los_acordados(): void
    {
        // Recompensas bajas para no premiar el voto masivo.
        $this->assertSame(2, config('kudos.voting.reward'));
        $this->assertSame(20, config('kudos.voting.diminishing_returns.threshold'));
        $this->assertSame(1, config('kudos.voting.diminishing_returns.new_reward'));
        $this->assertSame(20, config('kudos.voting.daily_cap'));

        $this->assertSame(1000, config('kudos.rewards.proposal_accepted'));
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
            ->assertJsonPath('meta.kudos_awarded', $reward)
            ->assertJsonPath('meta.total_kudos', $reward);

        $this->assertSame($reward, (int) $user->fresh()->total_kudos);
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
        $reward = config('kudos.voting.reward');
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $first = $this->vote($item);
        $first->assertCreated()->assertJsonPath('meta.kudos_awarded', $reward);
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

        $this->assertSame($reward, (int) $user->fresh()->total_kudos);
        $this->assertSame(1, KudosTransaction::where('user_id', $user->id)->count());
    }

    public function test_volver_a_votar_un_item_ya_premiado_no_gasta_el_cupo_diario(): void
    {
        config(['kudos.voting.daily_cap' => 2]);

        $reward = config('kudos.voting.reward');
        $user = $this->actingAsUser();
        $category = $this->createCategory();
        $itemA = $this->createItem($category, ['name' => 'Ítem A']);
        $itemB = $this->createItem($category, ['name' => 'Ítem B']);

        $first = $this->vote($itemA);
        $first->assertCreated()->assertJsonPath('meta.kudos_awarded', $reward);

        // Borrar y repetir el voto del ítem A no da kudos y tampoco debe gastar cupo.
        $this->deleteJson('/api/votes/'.$first->json('data.id'))->assertOk();
        $this->vote($itemA)
            ->assertCreated()
            ->assertJsonPath('meta.kudos_awarded', 0);

        $this->vote($itemB)
            ->assertCreated()
            ->assertJsonPath('meta.kudos_awarded', $reward);

        $this->assertSame(2 * $reward, (int) $user->fresh()->total_kudos);
    }

    public function test_por_encima_del_umbral_diario_la_recompensa_decrece(): void
    {
        config([
            'kudos.voting.reward' => 5,
            'kudos.voting.daily_cap' => 10,
            'kudos.voting.diminishing_returns.threshold' => 2,
            'kudos.voting.diminishing_returns.new_reward' => 1,
        ]);

        $user = $this->actingAsUser();
        $category = $this->createCategory();

        foreach ([5, 5, 1] as $i => $expected) {
            $this->vote($this->createItem($category, ['name' => "Ítem {$i}"]))
                ->assertCreated()
                ->assertJsonPath('meta.kudos_awarded', $expected);
        }

        $this->assertSame(11, (int) $user->fresh()->total_kudos);
    }

    public function test_por_encima_del_tope_diario_el_voto_cuenta_pero_no_da_kudos(): void
    {
        config(['kudos.voting.reward' => 5, 'kudos.voting.daily_cap' => 2]);

        $user = $this->actingAsUser();
        $category = $this->createCategory();

        foreach ([5, 5, 0] as $i => $expected) {
            $item = $this->createItem($category, ['name' => "Ítem {$i}"]);
            $this->vote($item)->assertCreated()->assertJsonPath('meta.kudos_awarded', $expected);
        }

        $this->assertSame(10, (int) $user->fresh()->total_kudos);
        $this->assertSame(2, KudosTransaction::where('user_id', $user->id)->count());
        $this->assertSame(1, (int) $item->fresh()->vote_count);
    }

    public function test_la_auditoria_de_kudos_no_detecta_desajustes_tras_votar(): void
    {
        $category = $this->createCategory();
        $items = [];
        foreach (range(1, 6) as $i) {
            $items[$i] = $this->createItem($category, ['name' => "Ítem {$i}"]);
        }

        $this->actingAsUser();

        // Tres votos, uno repetido, un skip, y borrar y volver a votar otro.
        foreach ([1, 2, 3] as $i) {
            $this->vote($items[$i])->assertCreated();
        }
        $this->vote($items[1], 3)->assertOk();
        $this->postJson('/api/votes', ['item_id' => $items[4]->id, 'type' => 'skip'])->assertCreated();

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

<?php

namespace Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_quien_tiene_la_cuenta_mas_reciente_le_falta_un_kudos_mas_que_la_diferencia(): void
    {
        User::factory()->count(9)->create(['total_kudos' => 500]);
        User::factory()->create(['total_kudos' => 80, 'created_at' => now()->subDay()]);
        $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position.rank', 11)
            ->assertJsonPath('meta.my_position.page', 2)
            ->assertJsonPath('meta.my_position.kudos_to_next', 31);
    }

    public function test_a_quien_tiene_la_cuenta_mas_antigua_le_basta_con_igualar(): void
    {
        User::factory()->create(['total_kudos' => 94]);
        $user = $this->actingAsUser(['total_kudos' => 60, 'created_at' => now()->subDay()]);

        $this->getJson('/api/users/ranking')->assertOk()->assertJsonPath('meta.my_position.kudos_to_next', 34);

        $user->forceFill(['total_kudos' => 94])->save();
        $this->getJson('/api/users/ranking')->assertOk()->assertJsonPath('meta.my_position.rank', 1);
    }

    public function test_entre_varios_empatados_cuenta_el_que_va_justo_delante(): void
    {
        User::factory()->create(['total_kudos' => 90, 'created_at' => now()->subDays(3)]);
        User::factory()->create(['total_kudos' => 90, 'created_at' => now()->subDay()]);
        $this->actingAsUser(['total_kudos' => 50, 'created_at' => now()->subDays(2)]);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position.rank', 3)
            ->assertJsonPath('meta.my_position.kudos_to_next', 40);
    }

    public function test_quien_va_primero_no_tiene_a_nadie_delante(): void
    {
        User::factory()->create(['total_kudos' => 10]);
        $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position.rank', 1)
            ->assertJsonPath('meta.my_position.kudos_to_next', null);
    }
}

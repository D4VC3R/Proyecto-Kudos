<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lo que el frontend pide al arrancar (/profile/minimal): los campos de la sesión y la posición de la
 * cabecera, con el mismo orden que el ranking de usuarios.
 */
class MinimalProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_posicion_de_la_cabecera_cuenta_a_los_que_tienen_mas_kudos(): void
    {
        User::factory()->count(2)->create(['total_kudos' => 100]);
        User::factory()->create(['total_kudos' => 10]);
        $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.ranking_position', 3);
    }

    public function test_con_empates_la_cabecera_y_el_ranking_dan_la_misma_posicion_tambien_tras_la_recompensa_diaria(): void
    {
        User::factory()->create(['total_kudos' => 50, 'created_at' => now()->subDays(2)]);
        User::factory()->create(['total_kudos' => 50, 'created_at' => now()->subDay()]);
        $user = $this->actingAsUser(['total_kudos' => 50]);

        $this->getJson('/api/profile/minimal')->assertOk()->assertJsonPath('data.ranking_position', 3);
        $this->getJson('/api/users/ranking')->assertOk()->assertJsonPath('meta.my_position.rank', 3);

        $this->postJson('/api/profile/daily-claim')->assertOk()->assertJsonPath('data.status', 'claimed');
        // Sanctum::actingAs reutiliza la misma instancia entre peticiones; en producción cada petición carga el usuario de nuevo.
        $user->refresh();

        $position = $this->getJson('/api/profile/minimal')->assertOk()->json('data.ranking_position');
        $ranking = $this->getJson('/api/users/ranking')->assertOk();

        $this->assertSame(1, $position);
        $ranking->assertJsonPath('meta.my_position.rank', 1)
            ->assertJsonPath('data.my_page_data.0.id', $user->id)
            ->assertJsonPath('data.my_page_data.0.rank', 1);
    }

    public function test_con_la_misma_fecha_de_alta_el_desempate_por_id_coincide(): void
    {
        $at = now()->subDay()->startOfSecond();
        User::factory()->count(2)->create(['total_kudos' => 50, 'created_at' => $at]);
        $user = $this->actingAsUser(['total_kudos' => 50, 'created_at' => $at]);

        $position = $this->getJson('/api/profile/minimal')->assertOk()->json('data.ranking_position');
        $ranking = $this->getJson('/api/users/ranking')->assertOk();
        $row = collect($ranking->json('data.my_page_data'))->firstWhere('id', $user->id);

        $this->assertSame($position, $ranking->json('meta.my_position.rank'));
        $this->assertNotNull($row);
        $this->assertSame($position, $row['rank']);
    }

    public function test_el_perfil_minimo_incluye_el_rol(): void
    {
        $this->actingAsUser();
        $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.is_admin', false);

        $this->actingAsAdmin();
        $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.is_admin', true);
    }
}

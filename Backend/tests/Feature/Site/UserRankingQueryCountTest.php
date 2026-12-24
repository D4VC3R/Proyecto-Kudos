<?php

namespace Tests\Feature\Site;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\TestCase;

/**
 * El ranking de usuarios no lanza una consulta por fila para saber si su perfil es público.
 */
class UserRankingQueryCountTest extends TestCase
{
    use CountsQueries, RefreshDatabase;

    private function countRankingQueries(int $expectedRows): int
    {
        return $this->countColdQueries(
            fn () => $this->getJson('/api/users/ranking')->assertOk()->assertJsonCount($expectedRows, 'data.top_page')
        );
    }

    public function test_el_ranking_hace_las_mismas_consultas_con_pocos_y_con_muchos_usuarios(): void
    {
        User::factory()->publicProfile()->count(2)->create();
        $few = $this->countRankingQueries(2);

        User::factory()->publicProfile()->count(8)->create();
        $many = $this->countRankingQueries(10);

        $this->assertSame($few, $many);
    }
}

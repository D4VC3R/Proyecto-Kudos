<?php

namespace Tests\Feature\Performance;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * El ranking de usuarios no lanza una consulta por fila para saber si su perfil es público.
 */
class UserRankingQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private function createRankedUsers(int $count): void
    {
        User::factory()->count($count)->create()->each(function (User $user): void {
            $user->forceFill(['username' => 'usuario_'.str_replace('-', '', substr($user->id, -12))])->save();
            $user->profile->update(['is_public' => true]);
        });
    }

    private function countRankingQueries(int $expectedRows): int
    {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/users/ranking')->assertOk()->assertJsonCount($expectedRows, 'data.top_page');

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_el_ranking_hace_las_mismas_consultas_con_pocos_y_con_muchos_usuarios(): void
    {
        $this->createRankedUsers(2);
        $few = $this->countRankingQueries(2);

        $this->createRankedUsers(8);
        $many = $this->countRankingQueries(10);

        $this->assertSame($few, $many);
    }
}

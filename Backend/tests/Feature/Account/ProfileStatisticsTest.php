<?php

namespace Tests\Feature\Account;

use App\Models\ItemComment;
use App\Models\Proposal;
use App\Models\User;
use App\Models\Vote;
use App\Services\Account\UserStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Estadísticas de GET /api/profile/statistics: recuentos por tipo de voto, favorita, propuestas y comentarios.
 */
class ProfileStatisticsTest extends TestCase
{
    use CreatesItems, InteractsWithUsers, RefreshDatabase;

    public function test_las_estadisticas_cuentan_cada_tipo_y_excluyen_lo_borrado(): void
    {
        $user = $this->actingAsUser();
        $categoryA = $this->createCategory('peliculas', 'Películas');
        $categoryB = $this->createCategory('series', 'Series');

        $itemA1 = $this->createItem($categoryA, ['name' => 'A1']);
        $itemA2 = $this->createItem($categoryA, ['name' => 'A2']);
        $itemB = $this->createItem($categoryB, ['name' => 'B']);
        $other = $this->createItem($categoryB, ['name' => 'Otro']);
        $other2 = $this->createItem($categoryB, ['name' => 'Otro 2']);
        $other3 = $this->createItem($categoryB, ['name' => 'Otro 3']);

        Vote::factory()->byUser($user)->forItem($itemA1)->withScore(8)->create();
        Vote::factory()->byUser($user)->forItem($itemA2)->withScore(9)->create();
        Vote::factory()->byUser($user)->forItem($itemB)->withScore(8)->create();
        Vote::factory()->byUser($user)->forItem($other)->create(['type' => Vote::TYPE_WANT, 'score' => null]);
        Vote::factory()->byUser($user)->forItem($other2)->create(['type' => Vote::TYPE_NOT_INTERESTED, 'score' => null]);
        Vote::factory()->byUser($user)->forItem($other3)->create(['type' => Vote::TYPE_SKIP, 'score' => null]);

        Proposal::factory()->accepted()->create(['creator_id' => $user->id, 'category_id' => $categoryA->id]);
        Proposal::factory()->accepted()->create(['creator_id' => $user->id, 'category_id' => $categoryA->id])->delete();
        Proposal::factory()->create(['creator_id' => $user->id, 'category_id' => $categoryA->id]);

        ItemComment::factory()->count(2)->create(['user_id' => $user->id, 'item_id' => $itemA1->id]);
        ItemComment::factory()->create(['user_id' => $user->id, 'item_id' => $itemA1->id])->delete();

        $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.total_votes', 3)
            ->assertJsonPath('data.total_want', 1)
            ->assertJsonPath('data.total_not_interested', 2)
            ->assertJsonPath('data.total_skips', 2)
            ->assertJsonPath('data.average_score', 8.3)
            ->assertJsonPath('data.average_rating', 83.3)
            ->assertJsonPath('data.favorite_category', 'Películas')
            ->assertJsonPath('data.accepted_proposals', 1)
            ->assertJsonPath('data.total_comments', 2);
    }

    public function test_sin_actividad_devuelve_ceros_y_nulos(): void
    {
        $this->actingAsUser();

        $response = $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.total_votes', 0)
            ->assertJsonPath('data.total_want', 0)
            ->assertJsonPath('data.total_not_interested', 0)
            ->assertJsonPath('data.total_skips', 0)
            ->assertJsonPath('data.average_score', null)
            ->assertJsonPath('data.average_rating', null)
            ->assertJsonPath('data.favorite_category', null)
            ->assertJsonPath('data.accepted_proposals', 0)
            ->assertJsonPath('data.total_comments', 0);

        $this->assertCount(12, $response->json('data'));
    }

    public function test_una_nota_media_de_0_no_es_no_tener_nota(): void
    {
        $user = $this->actingAsUser();
        Vote::factory()->byUser($user)->forItem($this->createItem($this->createCategory()))->rated(0)->create();

        $statistics = app(UserStatisticsService::class)->forUser($user);

        $this->assertSame(0.0, $statistics['average_rating']);
        $this->assertSame(0.0, $statistics['average_score']);
    }

    public function test_el_servicio_resuelve_las_estadisticas_en_dos_consultas(): void
    {
        $user = User::factory()->create();

        DB::enableQueryLog();
        app(UserStatisticsService::class)->forUser($user);

        $this->assertCount(2, DB::getQueryLog());
    }
}

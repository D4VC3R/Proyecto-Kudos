<?php

namespace Tests\Feature\Performance;

use App\Models\Category;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Las recomendaciones "Porque te gustó X" no lanzan consultas por fila: con los similares ya en caché, el número
 * de consultas no depende de cuántas filas salgan.
 */
class RecommendationQueryCountTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /**
     * Número de consultas de una petición con la caché de similares llena: la primera petición la rellena.
     */
    private function countWarmQueries(callable $request): int
    {
        $request();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $request();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * Valoración alta de un ítem de ese género, más un candidato del mismo género que forma su fila.
     */
    private function addLikedGenre(User $user, Category $category, string $genre, int $daysAgo): void
    {
        $seed = $this->createItem($category, ['name' => "Origen {$genre}", 'attributes' => ['genres' => [$genre]]]);
        $vote = Vote::factory()->byUser($user)->forItem($seed)->rated(9)->create();
        DB::table('votes')->where('id', $vote->id)->update(['updated_at' => now()->subDays($daysAgo)]);

        $this->createItem($category, ['name' => "Candidato {$genre}", 'attributes' => ['genres' => [$genre]]]);
    }

    public function test_las_recomendaciones_hacen_las_mismas_consultas_con_pocas_y_con_muchas_filas(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');

        $this->addLikedGenre($user, $peliculas, 'Drama', 10);
        $this->addLikedGenre($user, $peliculas, 'Comedia', 9);
        $this->addLikedGenre($user, $series, 'Terror', 8);

        $few = $this->countWarmQueries(function () {
            $this->getJson('/api/recommendations')->assertOk()->assertJsonCount(3, 'data');
        });

        $this->addLikedGenre($user, $series, 'Western', 2);
        $this->addLikedGenre($user, $peliculas, 'Musical', 1);

        $many = $this->countWarmQueries(function () {
            $this->getJson('/api/recommendations')->assertOk()->assertJsonCount(5, 'data');
        });

        $this->assertSame($few, $many);
    }

    public function test_los_similares_llevan_su_categoria_y_se_pueden_votar(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');

        $this->addLikedGenre($user, $peliculas, 'Drama', 3);
        $this->addLikedGenre($user, $series, 'Comedia', 2);
        $this->addLikedGenre($user, $peliculas, 'Terror', 1);

        $response = $this->getJson('/api/recommendations')->assertOk()->assertJsonPath('meta.strategy', 'content');

        $this->assertSame(['peliculas', 'series', 'peliculas'], $response->json('data.*.items.0.category.slug'));
        $this->assertSame([true, true, true], $response->json('data.*.items.0.can_vote'));
        $response->assertJsonMissingPath('data.0.items.0.user_vote')
            ->assertJsonPath('data.0.because.user_vote.score', 9);
    }
}

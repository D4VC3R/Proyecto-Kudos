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
 * Las recomendaciones "Porque te gustó X" y "Porque quieres ver X" no lanzan consultas por fila: con los similares ya en caché, el número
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
        $this->addSeed($user, $category, $genre, $daysAgo, ['type' => Vote::TYPE_VOTE, 'score' => 9]);
    }

    /**
     * Ítem de ese género en la wishlist, más un candidato del mismo género que forma su fila.
     */
    private function addWantedGenre(User $user, Category $category, string $genre, int $daysAgo): void
    {
        $this->addSeed($user, $category, $genre, $daysAgo, ['type' => Vote::TYPE_WANT, 'score' => null]);
    }

    private function addSeed(User $user, Category $category, string $genre, int $daysAgo, array $vote): void
    {
        $seed = $this->createItem($category, ['name' => "Origen {$genre}", 'attributes' => ['genres' => [$genre]]]);
        $vote = Vote::factory()->byUser($user)->forItem($seed)->create($vote);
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

    public function test_las_filas_de_la_wishlist_no_suman_consultas(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');
        foreach (['Drama', 'Comedia', 'Terror'] as $i => $genre) {
            $this->addLikedGenre($user, $peliculas, $genre, 10 - $i);
        }

        $countRows = fn (int $rows) => $this->countWarmQueries(
            fn () => $this->getJson('/api/recommendations')->assertOk()->assertJsonCount($rows, 'data')
        );

        $withoutWishlist = $countRows(3);
        $this->addWantedGenre($user, $series, 'Western', 2);
        $oneRow = $countRows(4);
        $this->addWantedGenre($user, $peliculas, 'Musical', 1);
        $twoRows = $countRows(5);

        $this->assertSame([$withoutWishlist, $withoutWishlist], [$oneRow, $twoRows]);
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

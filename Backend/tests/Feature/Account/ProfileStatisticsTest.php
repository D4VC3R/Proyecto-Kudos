<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\ItemComment;
use App\Models\Proposal;
use App\Models\User;
use App\Models\Vote;
use App\Services\Account\UserStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Estadísticas de GET /api/profile/statistics: recuentos, notas, actividad por mes, tiempo, los 100 mejores y récords.
 */
class ProfileStatisticsTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    private const PRIVATE_SECTIONS = ['ratings', 'by_category', 'monthly_activity', 'time_spent', 'records'];

    private function rate(User $user, Item $item, int $rating, array $attrs = []): Vote
    {
        return Vote::factory()->byUser($user)->forItem($item)->rated($rating)->create($attrs);
    }

    /** @return list<int> Los títulos de cada tramo de notas, de 0-9 a 90-100. */
    private function counts(array $ratings): array
    {
        return array_column($ratings['distribution'], 'count');
    }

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

        Vote::factory()->byUser($user)->forItem($itemA1)->rated(80)->create();
        Vote::factory()->byUser($user)->forItem($itemA2)->rated(90)->create();
        Vote::factory()->byUser($user)->forItem($itemB)->rated(80)->create();
        Vote::factory()->byUser($user)->forItem($other)->want()->create();
        Vote::factory()->byUser($user)->forItem($other2)->notInterested()->create();
        Vote::factory()->byUser($user)->forItem($other3)->notInterested()->create();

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
            ->assertJsonPath('data.average_rating', 83.3)
            ->assertJsonPath('data.favorite_category', 'Películas')
            ->assertJsonPath('data.accepted_proposals', 1)
            ->assertJsonPath('data.total_comments', 2);
    }

    public function test_sin_actividad_devuelve_ceros_y_nulos(): void
    {
        $this->travelTo('2026-03-31 10:00:00');
        $this->actingAsUser();
        $category = $this->createCategory();

        $noRatings = [
            'titles' => 0,
            'average' => null,
            'distribution' => array_map(
                fn (int $min) => ['min' => $min, 'max' => $min === 90 ? 100 : $min + 9, 'count' => 0],
                range(0, 90, 10)
            ),
        ];
        $months = ['2025-04', '2025-05', '2025-06', '2025-07', '2025-08', '2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03'];

        $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertExactJson(['data' => [
                'total_votes' => 0,
                'total_skips' => 0,
                'total_want' => 0,
                'total_not_interested' => 0,
                'average_rating' => null,
                'favorite_category' => null,
                'accepted_proposals' => 0,
                'total_comments' => 0,
                'current_login_streak' => 0,
                'max_login_streak' => 0,
                'total_kudos' => 0,
                'ratings' => $noRatings,
                'by_category' => [[
                    'category' => $category->only(['id', 'name', 'slug', 'icon']),
                    'ratings' => $noRatings,
                    'top_100' => ['rated' => 0, 'total' => 0],
                ]],
                'monthly_activity' => array_map(fn (string $month) => ['month' => $month, 'rated' => 0, 'imported' => 0], $months),
                'time_spent' => [
                    'movies' => ['hours' => 0, 'titles' => 0, 'without_data' => 0],
                    'series' => ['episodes' => 0, 'titles' => 0, 'without_data' => 0],
                ],
                'records' => ['oldest' => null, 'longest_movie' => null, 'contrarian' => null, 'busiest_month' => null],
            ]]);
    }

    public function test_una_nota_media_de_0_no_es_no_tener_nota(): void
    {
        $user = $this->actingAsUser();
        Vote::factory()->byUser($user)->forItem($this->createItem($this->createCategory()))->rated(0)->create();

        $statistics = app(UserStatisticsService::class)->forUser($user);

        $this->assertSame(0.0, $statistics['average_rating']);
    }

    public function test_las_notas_se_reparten_en_tramos_en_total_y_por_categoria(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory('peliculas', 'Películas', ['sort_order' => 1]);
        $series = $this->createCategory('series', 'Series', ['sort_order' => 2]);

        foreach ([0, 9, 10, 100] as $rating) {
            $this->rate($user, $this->createItem($movies), $rating);
        }
        $this->rate($user, $this->createItem($series), 90);
        Vote::factory()->byUser($user)->forItem($this->createItem($series))->want()->create();
        $this->rate(User::factory()->create(), $this->createItem($movies), 50);

        $data = $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.ratings.titles', 5)
            ->assertJsonPath('data.ratings.average', 41.8)
            ->assertJsonPath('data.by_category.0.category.slug', 'peliculas')
            ->assertJsonPath('data.by_category.0.ratings.titles', 4)
            ->assertJsonPath('data.by_category.0.ratings.average', 29.8)
            ->assertJsonPath('data.by_category.1.category.slug', 'series')
            ->assertJsonPath('data.by_category.1.ratings.titles', 1)
            ->assertJsonPath('data.by_category.1.ratings.average', 90)
            ->json('data');

        $this->assertSame([2, 1, 0, 0, 0, 0, 0, 0, 0, 2], $this->counts($data['ratings']));
        $this->assertSame([2, 1, 0, 0, 0, 0, 0, 0, 0, 1], $this->counts($data['by_category'][0]['ratings']));
        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0, 0, 1], $this->counts($data['by_category'][1]['ratings']));
    }

    public function test_la_actividad_cuenta_por_mes_y_separa_lo_importado(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();
        $rate = fn (array $attrs = []) => $this->rate($user, $this->createItem($category), 70, $attrs);

        // Fuera de los 12 meses, pero cuenta para el mes con más votos
        $this->travelTo('2025-03-31 23:59:59');
        $rate();
        $rate();
        $rate();

        $this->travelTo('2025-04-01 00:00:00');
        $rate();
        $wanted = Vote::factory()->byUser($user)->forItem($this->createItem($category))->want()->create();
        foreach (range(1, 4) as $ignored) {
            $imported = $rate(['imported_at' => now()]);
        }

        // Al valorar algo de la wishlist o cambiar una nota importada, cuenta en el mes del cambio y como hecho a mano
        $this->travelTo('2026-03-31 10:00:00');
        $wanted->update(['type' => Vote::TYPE_VOTE, 'rating' => 80]);
        $imported->update(['rating' => 90]);

        $activity = $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.records.busiest_month', ['month' => '2025-03', 'titles' => 3])
            ->json('data.monthly_activity');

        $this->assertCount(12, $activity);
        $this->assertSame(['month' => '2025-04', 'rated' => 1, 'imported' => 3], $activity[0]);
        $this->assertSame(['month' => '2025-05', 'rated' => 0, 'imported' => 0], $activity[1]);
        $this->assertSame(['month' => '2026-03', 'rated' => 2, 'imported' => 0], $activity[11]);
    }

    public function test_si_dos_meses_empatan_el_de_mas_votos_es_el_mas_reciente(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();

        foreach (['2026-02-10', '2026-01-10'] as $date) {
            $this->travelTo($date);
            $this->rate($user, $this->createItem($category), 70);
        }

        $this->getJson('/api/profile/statistics')->assertJsonPath('data.records.busiest_month', ['month' => '2026-02', 'titles' => 1]);
    }

    public function test_el_tiempo_suma_lo_valorado_y_dice_cuantos_titulos_no_tienen_el_dato(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');

        // La misma nota en varias, para que el recuento no dependa de cómo se agrupan
        $this->rate($user, $this->createItem($movies, ['attributes' => ['runtime' => 100]]), 70);
        $this->rate($user, $this->createItem($movies, ['attributes' => ['runtime' => 125]]), 70);
        $this->rate($user, $this->createItem($movies, ['attributes' => ['runtime' => null]]), 70);
        $this->rate($user, $this->createItem($movies, ['attributes' => []]), 40);
        $this->rate($user, $this->createItem($series, ['attributes' => ['episodes' => 62]]), 90);
        $this->rate($user, $this->createItem($series, ['attributes' => ['episodes' => 10]]), 30);
        $this->rate($user, $this->createItem($series), 30);
        Vote::factory()->byUser($user)->forItem($this->createItem($movies, ['attributes' => ['runtime' => 500]]))->want()->create();

        $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.time_spent', [
                'movies' => ['hours' => 3.8, 'titles' => 4, 'without_data' => 2],
                'series' => ['episodes' => 72, 'titles' => 3, 'without_data' => 1],
            ]);
    }

    public function test_los_100_mejores_de_cada_categoria_son_los_del_orden_de_mejor_valorados(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory('peliculas', 'Películas', ['sort_order' => 1]);
        $series = $this->createCategory('series', 'Series', ['sort_order' => 2]);

        // De mejor a peor: el 101.º ya no está entre los 100
        $best = collect(range(1, 101))->map(fn (int $position) => $this->createItem($movies, [
            'vote_count' => 10, 'vote_avg' => 50, 'bayes_score' => 100 - $position / 10,
        ]));
        $this->rate($user, $best[0], 70);
        $this->rate($user, $best[99], 70);
        $this->rate($user, $best[100], 70);
        Vote::factory()->byUser($user)->forItem($best[1])->want()->create();
        $this->rate(User::factory()->create(), $best[2], 70);

        $this->createItem($series, ['vote_count' => 1, 'vote_avg' => 50]);
        $this->createItem($series);

        $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.by_category.0.top_100', ['rated' => 2, 'total' => 100])
            ->assertJsonPath('data.by_category.1.top_100', ['rated' => 0, 'total' => 1]);
    }

    public function test_los_records_llevan_el_titulo_y_la_nota(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');

        $oldest = $this->createItem($series, ['released_at' => '1950-01-01', 'attributes' => ['runtime' => 900], 'vote_count' => 5, 'vote_avg' => 60]);
        $longest = $this->createItem($movies, ['released_at' => '2001-01-01', 'attributes' => ['runtime' => 201], 'vote_count' => 5, 'vote_avg' => 50]);
        $undated = $this->createItem($movies, ['released_at' => null, 'attributes' => ['runtime' => 90], 'vote_count' => 4, 'vote_avg' => 0]);

        $this->rate($user, $oldest, 70);
        $this->rate($user, $longest, 20);
        // La que más se aparta, pero con menos votos de los que hacen falta para hablar de comunidad
        $this->rate($user, $undated, 100);

        $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.records.oldest.item.id', $oldest->id)
            ->assertJsonPath('data.records.oldest.item.category.slug', 'series')
            ->assertJsonPath('data.records.oldest.rating', 70)
            ->assertJsonPath('data.records.longest_movie.item.id', $longest->id)
            ->assertJsonPath('data.records.longest_movie.rating', 20)
            ->assertJsonPath('data.records.longest_movie.minutes', 201)
            ->assertJsonPath('data.records.contrarian.item.id', $longest->id)
            ->assertJsonPath('data.records.contrarian.rating', 20);
    }

    public function test_un_titulo_que_no_se_puede_ver_no_cuenta(): void
    {
        $user = $this->actingAsUser();
        $attrs = ['released_at' => '1950-01-01', 'attributes' => ['runtime' => 200], 'vote_count' => 10, 'vote_avg' => 10];
        $visible = $this->createCategory('series', 'Series');
        $hidden = $this->createCategory('peliculas', 'Películas', ['is_active' => false]);

        $this->rate($user, $this->createItem($visible, ['status' => Item::STATUS_INACTIVE, ...$attrs]), 90);
        $this->rate($user, $this->createItem($hidden, $attrs), 90);

        $data = $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonCount(1, 'data.by_category')
            ->assertJsonPath('data.by_category.0.top_100', ['rated' => 0, 'total' => 0])
            ->assertJsonPath('data.ratings.titles', 0)
            ->assertJsonPath('data.time_spent.movies.titles', 0)
            ->assertJsonPath('data.records', ['oldest' => null, 'longest_movie' => null, 'contrarian' => null, 'busiest_month' => null])
            ->json('data');

        $this->assertSame(0, array_sum(array_column($data['monthly_activity'], 'rated')));
    }

    public function test_solo_las_ve_su_dueno(): void
    {
        $user = User::factory()->publicProfile(['show_dna' => true])->create(['username' => 'ana_99']);
        $this->rate($user, $this->createItem($this->createCategory()), 70);

        $this->getJson('/api/profile/statistics')->assertUnauthorized();
        $responses = [$this->getJson('/api/users/ana_99')];

        $this->actingAsUser();
        $responses[] = $this->getJson('/api/users/ana_99');

        $this->actingAs($user, 'sanctum');
        foreach (['/api/users/ana_99', '/api/profile', '/api/profile/minimal', '/api/profile/export'] as $url) {
            $responses[] = $this->getJson($url);
        }

        foreach ($responses as $response) {
            $data = $response->assertOk()->json('data');

            $this->assertEmpty(array_intersect(self::PRIVATE_SECTIONS, array_keys($data)));
        }
    }

    public function test_las_consultas_no_dependen_de_los_votos(): void
    {
        $user = User::factory()->create();
        $category = $this->createCategory();
        $rate = fn () => $this->rate($user, $this->createItem($category, [
            'released_at' => '2000-01-01', 'attributes' => ['runtime' => 100], 'vote_count' => 10, 'vote_avg' => 50,
        ]), 70);
        $queries = fn () => $this->countQueries(fn () => app(UserStatisticsService::class)->forUser($user));

        $rate();
        $withOne = $queries();
        for ($i = 0; $i < 20; $i++) {
            $rate();
        }

        $this->assertSame(11, $withOne);
        $this->assertSame($withOne, $queries());
    }
}

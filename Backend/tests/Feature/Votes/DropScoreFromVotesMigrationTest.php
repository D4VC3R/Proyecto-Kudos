<?php

namespace Tests\Feature\Votes;

use App\Models\Category;
use App\Models\Item;
use App\Models\Vote;
use App\Services\Items\ItemStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La migración que borra votes.score y pasa las medias de los ítems a la escala de 0 a 100.
 */
class DropScoreFromVotesMigrationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_24_000002_drop_score_from_votes_table.php');
    }

    public function test_antes_de_borrar_score_rellena_rating_con_su_valor(): void
    {
        $item = $this->createItem($this->createCategory());
        // Con las reglas posteriores no puede haber una valoración sin nota
        (require database_path('migrations/2026_12_25_000001_enforce_vote_and_item_rules.php'))->down();
        $this->migration()->down();

        $expected = [];
        // El segundo y el tercero son de una imagen anterior, que escribía score sin tocar rating
        foreach ([[7.3, 73, 73], [4, 80, 40], [0, null, 0], [null, null, null]] as [$score, $stored, $rating]) {
            $vote = Vote::factory()->forItem($item)->create([
                'type' => $score === null ? Vote::TYPE_WANT : Vote::TYPE_VOTE,
                'score' => $score, 'rating' => $stored, 'updated_at' => '2026-01-01 00:00:00',
            ]);
            $expected[$vote->id] = $rating;
        }
        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('votes', 'score'));
        $votes = DB::table('votes')->get();
        $this->assertEquals($expected, $votes->pluck('rating', 'id')->all());
        $this->assertSame(['2026-01-01 00:00:00'], $votes->pluck('updated_at')->unique()->all());
    }

    public function test_las_medias_cambian_de_escala_y_el_ranking_no_cambia_de_orden(): void
    {
        $ratings = [[100], [80, 80, 85, 90], [75, 80, 80, 80, 80], [0, 0, 10], [60, 65], [73, 80, 80], []];
        $categories = [$this->createCategory('peliculas', 'Películas'), $this->createCategory('series', 'Series')];
        foreach ($categories as $position => $category) {
            foreach (array_slice($ratings, $position) as $itemRatings) {
                $item = $this->createItem($category);
                array_map(fn (int $rating) => Vote::factory()->forItem($item)->rated($rating)->create(), $itemRatings);
            }
        }
        $service = app(ItemStatsService::class);
        Category::query()->pluck('id')->each($service->refreshCategoryMean(...));
        Item::query()->pluck('id')->each(fn (string $id) => $service->recalculate($id));
        $recalculated = $this->averages();
        $ranking = array_map($this->rankingIds(...), $categories);

        $this->migration()->down();

        $this->assertEqualsWithDelta(7.77, Item::query()->where('vote_count', 3)->max('vote_avg'), 0.001);
        $this->assertLessThanOrEqual(10, Item::query()->max('bayes_score'));
        $this->assertSame($ranking, array_map($this->rankingIds(...), $categories));

        $this->migration()->up();

        // Las medias convertidas son las mismas que da recalcularlas
        $this->assertEquals($recalculated, $this->averages());
        $this->assertSame($ranking, array_map($this->rankingIds(...), $categories));
    }

    public function test_el_down_recupera_la_nota_de_0_a_10(): void
    {
        $item = $this->createItem($this->createCategory());
        $rated = Vote::factory()->forItem($item)->rated(73)->create();
        $wanted = Vote::factory()->forItem($item)->want()->create();

        $this->migration()->down();

        $this->assertEquals([$rated->id => 7.3, $wanted->id => null], DB::table('votes')->pluck('score', 'id')->all());
    }

    /** @return array<string, array{float, float}> */
    private function averages(): array
    {
        return Item::query()->get()->mapWithKeys(fn (Item $item) => [$item->id => [(float) $item->vote_avg, (float) $item->bayes_score]])->all();
    }

    /** @return list<string> */
    private function rankingIds(Category $category): array
    {
        return $category->getRankingPaginator()->pluck('id')->all();
    }
}

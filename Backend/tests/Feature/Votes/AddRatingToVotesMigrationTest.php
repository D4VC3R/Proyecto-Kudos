<?php

namespace Tests\Feature\Votes;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Items\ItemStatsService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La migración que añade votes.rating y la rellena a partir de score.
 */
class AddRatingToVotesMigrationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_22_000003_add_rating_to_votes_table.php');
    }

    public function test_rellena_la_nota_de_cada_voto_sin_tocar_su_fecha(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('votes', 'rating'));

        $expected = [];
        foreach ([[0, 0], [0.5, 5], [7.5, 75], [10, 100], [null, null]] as [$score, $rating]) {
            $expected[$this->insertVote($item, $score)] = $rating;
        }
        $this->migration()->up();

        $votes = DB::table('votes')->get();
        $this->assertEquals($expected, $votes->pluck('rating', 'id')->all());
        $this->assertSame(['2026-01-01 00:00:00'], $votes->pluck('updated_at')->unique()->all());
    }

    public function test_la_base_de_datos_rechaza_una_nota_fuera_de_la_escala(): void
    {
        $vote = Vote::factory()->byUser(User::factory()->create())->forItem($this->createItem($this->createCategory()))->rated(8)->create();

        $this->expectException(QueryException::class);
        DB::table('votes')->where('id', $vote->id)->update(['rating' => 101]);
    }

    public function test_el_ranking_de_cada_categoria_no_cambia_de_orden(): void
    {
        $scores = [[10], [8, 8, 8.5, 9], [7.5, 8, 8, 8, 8], [0, 0, 1], [6, 6.5], []];
        $categories = [$this->createCategory('peliculas', 'Películas'), $this->createCategory('series', 'Series')];
        $this->migration()->down();
        foreach ($categories as $position => $category) {
            foreach (array_slice($scores, $position) as $itemScores) {
                $item = $this->createItem($category);
                array_map(fn (float $score) => $this->insertVote($item, $score), $itemScores);
            }
        }
        $this->recalculateAll();
        $before = array_map($this->rankingIds(...), $categories);

        $this->migration()->up();
        $this->assertSame($before, array_map($this->rankingIds(...), $categories));

        $this->recalculateAll();
        $this->assertSame($before, array_map($this->rankingIds(...), $categories));
    }

    /** Voto como lo guarda la imagen anterior, que no conoce rating. */
    private function insertVote(Item $item, ?float $score): string
    {
        $id = (string) str()->uuid();
        DB::table('votes')->insert([
            'id' => $id, 'type' => $score === null ? Vote::TYPE_WANT : Vote::TYPE_VOTE, 'score' => $score,
            'user_id' => User::factory()->create()->id, 'item_id' => $item->id,
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ]);

        return $id;
    }

    private function recalculateAll(): void
    {
        $service = app(ItemStatsService::class);
        Category::query()->pluck('id')->each(fn (string $id) => $service->refreshCategoryMean($id));
        Item::query()->pluck('id')->each(fn (string $id) => $service->recalculate($id));
    }

    /** @return list<string> */
    private function rankingIds(Category $category): array
    {
        return $category->getRankingPaginator()->pluck('id')->all();
    }
}

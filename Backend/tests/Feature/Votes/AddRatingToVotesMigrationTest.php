<?php

namespace Tests\Feature\Votes;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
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
        // Entonces aún existía score
        (require database_path('migrations/2026_12_24_000002_drop_score_from_votes_table.php'))->down();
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
        $vote = Vote::factory()->forItem($this->createItem($this->createCategory()))->rated(80)->create();

        $this->expectException(QueryException::class);
        DB::table('votes')->where('id', $vote->id)->update(['rating' => 101]);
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
}

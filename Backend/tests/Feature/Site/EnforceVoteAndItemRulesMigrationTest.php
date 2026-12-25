<?php

namespace Tests\Feature\Site;

use App\Models\Vote;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Las reglas de votos y títulos que impone la base de datos, y la migración que las añade.
 */
class EnforceVoteAndItemRulesMigrationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_25_000001_enforce_vote_and_item_rules.php');
    }

    #[TestWith(['vote', null, 'votes_rating_by_type_check'])]
    #[TestWith(['want', 80, 'votes_rating_by_type_check'])]
    #[TestWith(['not_interested', 0, 'votes_rating_by_type_check'])]
    #[TestWith(['skip', null, 'votes_type_check'])]
    public function test_la_base_de_datos_rechaza_un_voto_incoherente(string $type, ?int $rating, string $constraint): void
    {
        $vote = Vote::factory()->forItem($this->createItem($this->createCategory()))->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($constraint);
        DB::table('votes')->where('id', $vote->id)->update(['type' => $type, 'rating' => $rating]);
    }

    #[TestWith(['category_id'])]
    #[TestWith(['slug'])]
    public function test_la_base_de_datos_rechaza_un_titulo_sin_categoria_o_sin_slug(string $column): void
    {
        $item = $this->createItem($this->createCategory());

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('null value in column "'.$column.'"');
        DB::table('items')->where('id', $item->id)->update([$column => null]);
    }

    public function test_la_base_de_datos_rechaza_borrar_una_categoria_con_titulos(): void
    {
        $category = $this->createCategory();
        $this->createItem($category);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('items_category_id_foreign');
        DB::table('categories')->where('id', $category->id)->delete();
    }

    public function test_los_skip_pasan_a_not_interested_sin_cambiar_su_fecha(): void
    {
        $this->migration()->down();
        $vote = Vote::factory()->forItem($this->createItem($this->createCategory()))->unrated('skip')
            ->create(['updated_at' => '2026-01-01 00:00:00']);

        $this->migration()->up();

        $this->assertDatabaseHas('votes', ['id' => $vote->id, 'type' => 'not_interested', 'updated_at' => '2026-01-01 00:00:00']);
    }

    public function test_se_detiene_sin_cambiar_nada_y_dice_que_filas_incumplen(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category);
        $this->migration()->down();

        $skip = Vote::factory()->forItem($item)->unrated('skip')->create();
        $unrated = Vote::factory()->forItem($item)->create(['rating' => null]);
        $ratedWant = Vote::factory()->forItem($item)->want()->create(['rating' => 80]);
        $withoutCategory = $this->createItem($category);
        $withoutSlug = $this->createItem($category);
        $withoutSlug->delete();
        DB::table('items')->where('id', $withoutCategory->id)->update(['category_id' => null]);
        DB::table('items')->where('id', $withoutSlug->id)->update(['slug' => null]);

        try {
            $this->migration()->up();
            $this->fail('La migración no se ha detenido.');
        } catch (RuntimeException $e) {
            foreach ([$unrated, $ratedWant, $withoutCategory, $withoutSlug] as $row) {
                $this->assertStringContainsString($row->id, $e->getMessage());
            }
            $this->assertStringNotContainsString($skip->id, $e->getMessage());
            $this->assertStringNotContainsString($item->id, $e->getMessage());
        }

        $this->assertDatabaseHas('votes', ['id' => $skip->id, 'type' => 'skip']);
        $this->assertDatabaseHas('votes', ['id' => $unrated->id, 'type' => 'vote', 'rating' => null]);
    }
}

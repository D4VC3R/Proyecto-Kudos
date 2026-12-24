<?php

namespace Tests\Feature\Votes;

use App\Models\Vote;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La nota de 0 a 100 (rating) al votar y las medias que salen de ella.
 */
class VoteRatingTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    #[TestWith([0], 'el mínimo')]
    #[TestWith([100], 'el máximo')]
    #[TestWith([73], 'una nota intermedia')]
    public function test_al_votar_y_al_cambiar_el_voto_se_guarda_la_nota(int $rating): void
    {
        $category = $this->createCategory();
        $user = $this->actingAsUser();
        $existing = Vote::factory()->byUser($user)->forItem($this->createItem($category))->rated(50)->create();

        $responses = [
            $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => $rating])->assertCreated(),
            $this->putJson("/api/votes/{$existing->id}", ['rating' => $rating])->assertOk(),
        ];

        foreach ($responses as $response) {
            $response->assertJsonPath('data.rating', $rating)->assertJsonMissingPath('data.score');
            $this->assertDatabaseHas('votes', ['id' => $response->json('data.id'), 'rating' => $rating]);
        }
    }

    public function test_la_nota_de_0_a_10_ya_no_se_acepta(): void
    {
        $category = $this->createCategory();
        $user = $this->actingAsUser();
        $wanted = Vote::factory()->byUser($user)->forItem($this->createItem($category))->want()->create();

        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'score' => 8])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
        $this->putJson("/api/votes/{$wanted->id}", ['type' => 'vote', 'score' => 8])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
    }

    /** @return array<string, array{mixed}> */
    public static function rejectedRatings(): array
    {
        return [
            'por debajo del mínimo' => [-1],
            'por encima del máximo' => [101],
            'con decimales' => [72.5],
            'un texto' => ['bien'],
        ];
    }

    #[DataProvider('rejectedRatings')]
    public function test_una_nota_fuera_de_la_escala_devuelve_422(mixed $rating): void
    {
        $category = $this->createCategory();
        $user = $this->actingAsUser();
        $existing = Vote::factory()->byUser($user)->forItem($this->createItem($category))->rated(50)->create();

        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => $rating])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
        $this->putJson("/api/votes/{$existing->id}", ['rating' => $rating])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);

        $this->assertDatabaseCount('votes', 1);
        $this->assertDatabaseHas('votes', ['id' => $existing->id, 'rating' => 50]);
    }

    public function test_la_base_de_datos_rechaza_una_nota_fuera_de_la_escala(): void
    {
        $vote = Vote::factory()->forItem($this->createItem($this->createCategory()))->rated(80)->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('votes_rating_check');
        DB::table('votes')->where('id', $vote->id)->update(['rating' => 101]);
    }

    public function test_want_con_nota_devuelve_422_aunque_sea_un_0(): void
    {
        $category = $this->createCategory();
        $user = $this->actingAsUser();
        $wanted = Vote::factory()->byUser($user)->forItem($this->createItem($category))->want()->create();

        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'want', 'rating' => 0])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
        $this->putJson("/api/votes/{$wanted->id}", ['type' => 'not_interested', 'rating' => 0])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
    }

    public function test_un_want_pasa_a_valoracion_con_un_0(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $wanted = Vote::factory()->byUser($user)->forItem($item)->want()->create();

        $this->putJson("/api/votes/{$wanted->id}", ['type' => 'vote', 'rating' => 0])
            ->assertOk()
            ->assertJsonPath('data.type', 'vote')
            ->assertJsonPath('data.rating', 0);
    }

    public function test_una_media_de_0_se_distingue_de_no_tener_votos(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category);
        $unrated = $this->createItem($category);
        $this->actingAsUser();

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 0])->assertCreated();

        $detail = $this->getJson("/api/items/{$item->id}")->assertOk()->assertJsonPath('data.user_vote.rating', 0);
        $this->assertEquals(0, $detail->json('data.rating_avg'));
        $this->assertNotNull($detail->json('data.rating_avg'));
        $this->getJson("/api/items/{$unrated->id}")->assertOk()->assertJsonPath('data.rating_avg', null);
    }

    public function test_la_media_de_los_listados_y_del_ranking_va_de_0_a_100(): void
    {
        $category = $this->createCategory();
        $item = $this->createItem($category);
        foreach ([73, 80, 80] as $rating) {
            $this->actingAsUser();
            $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => $rating])->assertCreated();
        }

        $this->getJson("/api/items/{$item->id}")
            ->assertJsonPath('data.rating_avg', 77.7)
            ->assertJsonMissingPath('data.vote_avg')
            ->assertJsonMissingPath('data.vote_distribution');
        $this->getJson('/api/items')->assertJsonPath('data.0.rating_avg', 77.7)->assertJsonPath('data.0.user_vote.rating', 80);
        $this->getJson("/api/categories/{$category->slug}/ranking")->assertJsonPath('data.ranking.0.rating_avg', 77.7);
    }
}

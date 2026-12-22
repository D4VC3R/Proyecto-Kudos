<?php

namespace Tests\Feature\Votes;

use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La nota de 0 a 100 (rating) al votar, junto a la heredada de 0 a 10 (score).
 */
class VoteRatingTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /** @return array<string, array{array<string, int|float>, int, float}> */
    public static function acceptedNotes(): array
    {
        return [
            'el mínimo' => [['rating' => 0], 0, 0.0],
            'el máximo' => [['rating' => 100], 100, 10.0],
            'una nota sin equivalente en medios puntos' => [['rating' => 73], 73, 7.3],
            'solo la heredada' => [['score' => 7.5], 75, 7.5],
            'un 0 en la heredada' => [['score' => 0], 0, 0.0],
            'las dos: vale rating' => [['rating' => 0, 'score' => 8], 0, 0.0],
        ];
    }

    #[DataProvider('acceptedNotes')]
    public function test_al_votar_y_al_cambiar_el_voto_se_guardan_las_dos_notas(array $note, int $rating, float $score): void
    {
        $category = $this->createCategory();
        $user = $this->actingAsUser();
        $existing = Vote::factory()->byUser($user)->forItem($this->createItem($category))->rated(5)->create();

        $responses = [
            $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', ...$note])->assertCreated(),
            $this->putJson("/api/votes/{$existing->id}", $note)->assertOk(),
        ];

        foreach ($responses as $response) {
            $response->assertJsonPath('data.rating', $rating);
            $this->assertEquals($score, $response->json('data.score'));
            $this->assertDatabaseHas('votes', ['id' => $response->json('data.id'), 'rating' => $rating, 'score' => $score]);
        }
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
        $existing = Vote::factory()->byUser($user)->forItem($this->createItem($category))->rated(5)->create();

        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => $rating])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
        $this->putJson("/api/votes/{$existing->id}", ['rating' => $rating])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);

        $this->assertDatabaseCount('votes', 1);
        $this->assertDatabaseHas('votes', ['id' => $existing->id, 'rating' => 50]);
    }

    public function test_want_con_nota_devuelve_422_aunque_sea_un_0(): void
    {
        $category = $this->createCategory();
        $user = $this->actingAsUser();
        $wanted = Vote::factory()->byUser($user)->forItem($this->createItem($category))->create(['type' => Vote::TYPE_WANT, 'score' => null]);

        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'want', 'rating' => 0])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
        $this->putJson("/api/votes/{$wanted->id}", ['type' => 'not_interested', 'rating' => 0])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['rating']]]);
    }

    public function test_un_want_pasa_a_valoracion_con_un_0(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $wanted = Vote::factory()->byUser($user)->forItem($item)->create(['type' => Vote::TYPE_WANT, 'score' => null]);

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

        $this->getJson("/api/items/{$item->id}")->assertJsonPath('data.rating_avg', 77.7)->assertJsonPath('data.vote_avg', 7.77);
        $this->getJson('/api/items')->assertJsonPath('data.0.rating_avg', 77.7)->assertJsonPath('data.0.user_vote.rating', 80);
        $this->getJson("/api/categories/{$category->slug}/ranking")->assertJsonPath('data.ranking.0.rating_avg', 77.7);
    }

    public function test_la_nota_que_cambia_la_imagen_anterior_se_lee_bien(): void
    {
        $user = $this->actingAsUser();
        $vote = Vote::factory()->byUser($user)->forItem($this->createItem($this->createCategory()))->rated(8)->create();

        // La imagen anterior solo conoce score
        DB::table('votes')->where('id', $vote->id)->update(['score' => 4]);

        $this->getJson('/api/votes/my-votes')->assertOk()->assertJsonPath('data.0.rating', 40);
    }
}

<?php

namespace Tests\Feature\Votes;

use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Tipos de voto: vote, want y not_interested (skip se normaliza a not_interested).
 */
class VoteTypesTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /**
     * Ítem con medias falsas: si algo las recalculase, quedarían a 0.
     */
    private function itemWithFakeStats()
    {
        return $this->createItem($this->createCategory(), ['vote_avg' => 70, 'vote_count' => 2]);
    }

    /**
     * El usuario autenticado emite un vote, un want, un not_interested y un skip heredado en cuatro ítems.
     */
    private function userWithOneOfEachType()
    {
        $category = $this->createCategory();
        $item1 = $this->createItem($category);
        $item2 = $this->createItem($category);
        $item3 = $this->createItem($category);
        $item4 = $this->createItem($category);
        $user = $this->actingAsUser();

        $this->postJson('/api/votes', ['item_id' => $item1->id, 'type' => 'vote', 'rating' => 80])->assertCreated();
        $this->postJson('/api/votes', ['item_id' => $item2->id, 'type' => 'want'])->assertCreated();
        $this->postJson('/api/votes', ['item_id' => $item3->id, 'type' => 'not_interested'])->assertCreated();
        Vote::factory()->byUser($user)->forItem($item4)->unrated(Vote::TYPE_SKIP)->create();

        return $user;
    }

    #[TestWith(['want', 'want'])]
    #[TestWith(['not_interested', 'not_interested'])]
    #[TestWith(['skip', 'not_interested'])]
    public function test_un_voto_sin_nota_se_guarda_sin_cambiar_la_media_ni_dar_kudos(string $type, string $saved): void
    {
        $user = $this->actingAsUser();
        $item = $this->itemWithFakeStats();

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => $type])
            ->assertCreated()
            ->assertJsonPath('data.type', $saved)
            ->assertJsonPath('meta.vote_type', $saved)
            ->assertJsonPath('meta.kudos_awarded', 0);

        $this->assertDatabaseHas('votes', ['user_id' => $user->id, 'item_id' => $item->id, 'type' => $saved, 'rating' => null]);
        $this->assertDatabaseCount('votes', 1);
        $this->assertDatabaseCount('kudos_transactions', 0);
        $this->assertSame(0, (int) $user->fresh()->total_kudos);

        $item = $item->fresh();
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertEquals(70, (float) $item->vote_avg);
    }

    #[TestWith([['type' => 'want', 'rating' => 80], 'rating'])]
    #[TestWith([['type' => 'not_interested', 'rating' => 80], 'rating'])]
    #[TestWith([['type' => 'skip', 'rating' => 80], 'rating'])]
    #[TestWith([['type' => 'vote'], 'rating'])]
    #[TestWith([['type' => 'favorite'], 'type'])]
    #[TestWith([['type' => 'vote', 'rating' => 80, 'item_id' => '123'], 'item_id'])]
    public function test_un_voto_no_valido_devuelve_422(array $payload, string $field): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory());

        $this->postJson('/api/votes', ['item_id' => $item->id, ...$payload])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => [$field]]]);

        $this->assertDatabaseCount('votes', 0);
    }

    #[TestWith(['want', 'already_wanted'])]
    #[TestWith(['not_interested', 'already_skipped'])]
    public function test_un_voto_sin_nota_repetido_devuelve_el_existente(string $type, string $reason): void
    {
        $this->actingAsUser();
        $payload = ['item_id' => $this->createItem($this->createCategory())->id, 'type' => $type];

        $voteId = $this->postJson('/api/votes', $payload)->assertCreated()->json('data.id');

        $this->postJson('/api/votes', $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $voteId)
            ->assertJsonPath('meta.was_existing', true)
            ->assertJsonPath('meta.reason', $reason);

        $this->assertDatabaseCount('votes', 1);
    }

    public function test_las_medias_solo_cuentan_los_votos_valorados(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->actingAsUser();
        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80])->assertCreated();

        $this->actingAsUser();
        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'want'])->assertCreated();

        $this->actingAsUser();
        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'not_interested'])->assertCreated();

        $item = $item->fresh();
        $this->assertSame(1, (int) $item->vote_count);
        $this->assertEquals(80, (float) $item->vote_avg);
    }

    public function test_borrar_un_want_no_recalcula_la_media(): void
    {
        $this->actingAsUser();
        $item = $this->itemWithFakeStats();

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'want'])
            ->assertCreated()
            ->json('data.id');

        $this->deleteJson("/api/votes/{$voteId}")->assertOk();

        $item = $item->fresh();
        $this->assertSame(2, (int) $item->vote_count);
        $this->assertEquals(70, (float) $item->vote_avg);
    }

    public function test_mis_votos_filtra_por_los_tipos_nuevos(): void
    {
        $this->userWithOneOfEachType();

        $this->getJson('/api/votes/my-votes?type=want')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'want');

        $this->getJson('/api/votes/my-votes?type=vote')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/votes/my-votes?type=not_interested')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/votes/my-votes?type=skip')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_mis_votos_rechaza_un_tipo_desconocido(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/votes/my-votes?type=favorite')->assertStatus(422);
    }

    public function test_las_estadisticas_del_perfil_cuentan_cada_tipo(): void
    {
        $this->userWithOneOfEachType();

        $response = $this->getJson('/api/profile/statistics')
            ->assertOk()
            ->assertJsonPath('data.total_votes', 1)
            ->assertJsonPath('data.total_want', 1)
            ->assertJsonPath('data.total_not_interested', 2)
            ->assertJsonPath('data.total_skips', 2);

        $this->assertEquals(80, $response->json('data.average_rating'));
    }

    public function test_user_vote_incluye_el_tipo_en_el_detalle(): void
    {
        // El ítem se crea antes de autenticar: así su creador es otro usuario.
        $item = $this->createItem($this->createCategory());
        $this->actingAsUser();

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'want'])->assertCreated();

        $this->getJson("/api/items/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.user_vote.type', 'want')
            ->assertJsonPath('data.user_vote.rating', null);
    }

    public function test_user_vote_incluye_el_tipo_en_el_listado(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->actingAsUser();

        $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'not_interested'])->assertCreated();

        $this->getJson('/api/items?category_slug=peliculas')
            ->assertOk()
            ->assertJsonPath('data.0.user_vote.type', 'not_interested');
    }
}

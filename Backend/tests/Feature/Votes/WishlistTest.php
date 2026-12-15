<?php

namespace Tests\Feature\Votes;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Wishlist: GET /api/votes/my-votes?type=want y las transiciones desde ella.
 */
class WishlistTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = $this->createCategory();
    }

    /**
     * Crea un voto "want" del usuario sobre un ítem nuevo, con la fecha de alta indicada.
     */
    private function createWant(User $user, ?string $createdAt = null, array $itemAttrs = []): Vote
    {
        $item = $this->createItem($this->category, $itemAttrs);
        $attrs = ['type' => 'want', 'score' => null];

        if ($createdAt !== null) {
            $attrs['created_at'] = $createdAt;
        }

        return Vote::factory()->byUser($user)->forItem($item)->create($attrs);
    }

    private function wishlistItemIds($response): array
    {
        return collect($response->json('data'))->pluck('item_id')->all();
    }

    public function test_la_wishlist_solo_devuelve_los_want_del_usuario(): void
    {
        $user = $this->actingAsUser();
        $want = $this->createWant($user);
        $this->createWant(User::factory()->create());

        $voted = $this->createItem($this->category);
        Vote::factory()->byUser($user)->forItem($voted)->withScore(8)->create();
        $skipped = $this->createItem($this->category);
        Vote::factory()->byUser($user)->forItem($skipped)->create(['type' => 'not_interested', 'score' => null]);

        $this->getJson('/api/votes/my-votes?type=want')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'want')
            ->assertJsonPath('data.0.item_id', $want->item_id);
    }

    public function test_la_wishlist_ordena_por_fecha_de_alta_mas_reciente_primero(): void
    {
        $user = $this->actingAsUser();
        $a = $this->createWant($user, '2026-01-10 10:00:00');
        $b = $this->createWant($user, '2026-01-12 10:00:00');
        $c = $this->createWant($user, '2026-01-11 10:00:00');

        $response = $this->getJson('/api/votes/my-votes?type=want')->assertOk();

        $this->assertSame([$b->item_id, $c->item_id, $a->item_id], $this->wishlistItemIds($response));
    }

    public function test_la_wishlist_desempata_por_id_con_la_misma_fecha(): void
    {
        $user = $this->actingAsUser();
        $a = $this->createWant($user, '2026-01-10 10:00:00');
        $b = $this->createWant($user, '2026-01-10 10:00:00');

        $response = $this->getJson('/api/votes/my-votes?type=want')->assertOk();

        $expected = collect([$a->id, $b->id])->sortDesc()->values()->all();
        $this->assertSame($expected, collect($response->json('data'))->pluck('id')->all());
    }

    public function test_la_wishlist_incluye_la_fecha_de_lanzamiento_del_item(): void
    {
        $user = $this->actingAsUser();
        $this->createWant($user, '2026-01-10 10:00:00', ['released_at' => '2027-03-12']);
        $this->createWant($user, '2026-01-11 10:00:00', ['released_at' => null]);

        $response = $this->getJson('/api/votes/my-votes?type=want')
            ->assertOk()
            ->assertJsonStructure(['data' => [['item' => ['released_at']]]]);

        $releasedAt = collect($response->json('data'))->pluck('item.released_at')->all();
        $this->assertSame([null, '2027-03-12'], $releasedAt);
    }

    public function test_valorar_desde_la_wishlist_la_saca_de_la_lista(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->category);

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'want'])
            ->assertCreated()
            ->json('data.id');

        $this->putJson("/api/votes/{$voteId}", ['type' => 'vote', 'score' => 8])
            ->assertOk()
            ->assertJsonPath('meta.vote_type', 'vote');

        $this->getJson('/api/votes/my-votes?type=want')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/votes/my-votes?type=vote')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.score', 8);
    }

    public function test_quitar_de_la_wishlist_como_no_interesado_la_saca_de_la_lista(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->category);

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'want'])
            ->assertCreated()
            ->json('data.id');

        $this->putJson("/api/votes/{$voteId}", ['type' => 'not_interested'])->assertOk();

        $this->getJson('/api/votes/my-votes?type=want')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/votes/my-votes?type=not_interested')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'not_interested');
    }

    public function test_borrar_un_want_lo_saca_de_la_wishlist(): void
    {
        $this->actingAsUser();
        $item = $this->createItem($this->category);

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'want'])
            ->assertCreated()
            ->json('data.id');

        $this->deleteJson("/api/votes/{$voteId}")->assertOk();

        $this->getJson('/api/votes/my-votes?type=want')->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertDatabaseMissing('votes', ['id' => $voteId]);
    }

    public function test_un_item_quitado_de_la_wishlist_vuelve_a_la_cola_de_descubrir(): void
    {
        $user = $this->actingAsUser();
        $want = $this->createWant($user);
        $url = "/api/categories/{$this->category->slug}/next-item";

        $this->getJson($url)->assertNoContent();

        $this->deleteJson("/api/votes/{$want->id}")->assertOk();

        $this->getJson($url)->assertOk()->assertJsonPath('data.id', $want->item_id);
    }

    public function test_la_wishlist_se_filtra_por_categoria(): void
    {
        $user = $this->actingAsUser();
        $this->createWant($user);
        $series = $this->createCategory('series', 'Series');
        $wanted = $this->createItem($series);
        Vote::factory()->byUser($user)->forItem($wanted)->create(['type' => 'want', 'score' => null]);
        $voted = $this->createItem($series);
        Vote::factory()->byUser($user)->forItem($voted)->withScore(8)->create();

        $response = $this->getJson('/api/votes/my-votes?type=want&category_slug=series')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$wanted->id], $this->wishlistItemIds($response));
    }

    public function test_available_on_deja_lo_que_ya_ha_salido_en_esa_fecha_o_no_tiene_fecha(): void
    {
        $user = $this->actingAsUser();
        $undated = $this->createWant($user, '2026-01-10 10:00:00', ['released_at' => null]);
        $past = $this->createWant($user, '2026-01-11 10:00:00', ['released_at' => '2020-05-01']);
        $sameDay = $this->createWant($user, '2026-01-12 10:00:00', ['released_at' => '2026-03-12']);
        $this->createWant($user, '2026-01-13 10:00:00', ['released_at' => '2026-03-13']);

        $response = $this->getJson('/api/votes/my-votes?type=want&available_on=2026-03-12')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->assertSame([$sameDay->item_id, $past->item_id, $undated->item_id], $this->wishlistItemIds($response));
    }

    public function test_available_on_deja_fuera_los_items_que_no_se_pueden_abrir(): void
    {
        $user = $this->actingAsUser();
        $this->createWant($user)->item->update(['status' => Item::STATUS_INACTIVE]);
        $this->createWant($user)->item->delete();
        $hidden = $this->createItem($this->createCategory('series', 'Series'));
        Vote::factory()->byUser($user)->forItem($hidden)->create(['type' => 'want', 'score' => null]);
        $hidden->category->update(['is_active' => false]);

        $this->getJson('/api/votes/my-votes?type=want&available_on='.today()->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_random_elige_entre_toda_la_wishlist_y_no_solo_entre_lo_mas_reciente(): void
    {
        $user = $this->actingAsUser();
        $wants = collect(range(1, 4))->map(fn () => $this->createWant($user));

        $picked = collect(range(1, 60))
            ->flatMap(fn () => $this->wishlistItemIds(
                $this->getJson('/api/votes/my-votes?type=want&random=1&per_page=1')->assertOk()->assertJsonPath('meta.total', 4)
            ))
            ->unique()
            ->values();

        // La probabilidad de que falte alguno en 60 intentos es de 1 entre 7 millones
        $this->assertEqualsCanonicalizing($wants->pluck('item_id')->all(), $picked->all());
    }

    public function test_random_respeta_la_categoria_la_fecha_y_el_item_excluido(): void
    {
        $user = $this->actingAsUser();
        $this->createWant($user);
        $series = $this->createCategory('series', 'Series');
        [$previous, $other, $upcoming] = [
            $this->createItem($series, ['released_at' => '2020-01-01']),
            $this->createItem($series, ['released_at' => null]),
            $this->createItem($series, ['released_at' => '2026-03-13']),
        ];
        foreach ([$previous, $other, $upcoming] as $item) {
            Vote::factory()->byUser($user)->forItem($item)->create(['type' => 'want', 'score' => null]);
        }

        $response = $this->getJson('/api/votes/my-votes?type=want&category_slug=series&available_on=2026-03-12'
            ."&random=1&per_page=1&exclude_item_id={$previous->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$other->id], $this->wishlistItemIds($response));
    }

    public function test_los_parametros_de_elegir_se_validan(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/votes/my-votes?available_on=12-03-2026&exclude_item_id=no-es-uuid&random=quizas')
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['available_on', 'exclude_item_id', 'random']]]);
    }
}

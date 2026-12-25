<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Services\Account\KudosService;
use App\Services\Social\ConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Página «Tus kudos»: movimientos propios y cómo ganar más.
 */
class KudosHistoryTest extends TestCase
{
    use CountsQueries, CreatesConversations, CreatesItems, RefreshDatabase;

    private User $ana;

    private KudosService $kudos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->person('ana');
        $this->kudos = app(KudosService::class);
    }

    /** Lo que enlaza el único movimiento con ese motivo. */
    private function subject(string $reason): ?array
    {
        return collect($this->as($this->ana)->getJson('/api/profile/kudos')->assertOk()->json('data'))->where('reason', $reason)->sole()['subject'];
    }

    /** @return list<array<string, mixed>> */
    private function rewards(): array
    {
        return $this->as($this->ana)->getJson('/api/profile/kudos/rewards')->assertOk()->json('data.rewards');
    }

    private function progress(string $reason): ?array
    {
        return collect($this->rewards())->where('reason', $reason)->sole()['progress'];
    }

    public function test_da_los_movimientos_propios_del_mas_nuevo_al_mas_antiguo_y_por_paginas(): void
    {
        $this->freezeSecond();
        config(['kudos.movements_per_page' => 2]);
        $item = $this->createItem($this->createCategory('series', 'Series'));
        $this->kudos->processReview($this->ana, $item->id);
        $this->kudos->processReview($this->person('berto'), $item->id);
        $this->travel(1)->days();
        Vote::factory()->byUser($this->ana)->forItem($item)->rated(80)->create();
        $this->kudos->processRating($this->ana, $item->id, fromWishlist: false);

        $first = $this->as($this->ana)->getJson('/api/profile/kudos')->assertOk()
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3]);
        $this->assertEqualsCanonicalizing(['Título valorado', 'Primera valoración en Series'], $first->json('data.*.label'));

        $this->getJson('/api/profile/kudos?page=2')->assertOk()->assertExactJson([
            'data' => [[
                'id' => $this->ana->kudosTransactions()->where('reason', KudosTransaction::REASON_REVIEW)->sole()->id,
                'reason' => 'review_written',
                'label' => 'Reseña publicada',
                'kudos_amount' => 20,
                'created_at' => now()->subDay()->toIso8601String(),
                'subject' => ['type' => 'item', 'id' => $item->id, 'name' => $item->name, 'category_slug' => 'series'],
            ]],
            'meta' => ['current_page' => 2, 'last_page' => 2, 'per_page' => 2, 'total' => 3],
        ]);
        $this->getJson('/api/profile/kudos?page=0')->assertUnprocessable();
    }

    public function test_todos_los_motivos_tienen_texto(): void
    {
        $reasons = array_filter((new \ReflectionClass(KudosTransaction::class))->getConstants(), 'is_string');
        $reasons = array_filter($reasons, fn (string $constant) => str_starts_with($constant, 'REASON_'), ARRAY_FILTER_USE_KEY);

        $this->assertCount(12, array_unique(array_map(KudosTransaction::label(...), $reasons)));
    }

    public function test_un_titulo_oculto_o_borrado_deja_de_enlazarse(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->kudos->processReview($this->ana, $item->id);

        $item->update(['status' => Item::STATUS_INACTIVE]);
        $this->assertNull($this->subject(KudosTransaction::REASON_REVIEW));

        $item->update(['status' => Item::STATUS_ACTIVE]);
        $this->assertNotNull($this->subject(KudosTransaction::REASON_REVIEW));

        $item->delete();
        $this->assertNull($this->subject(KudosTransaction::REASON_REVIEW));
    }

    public function test_un_me_gusta_enlaza_la_lista_propia_sin_decir_de_quien_es(): void
    {
        $list = UserList::factory()->for($this->ana)->public()->create(['title' => 'Cine de tarde']);
        $berto = $this->person('berto');
        $this->kudos->processListLiked($this->ana, $list->id, $berto->id);

        $this->assertSame(['type' => 'list', 'name' => 'Cine de tarde', 'slug' => $list->slug], $this->subject(KudosTransaction::REASON_LIST_LIKED));
        $response = $this->getJson('/api/profile/kudos')->getContent();
        $this->assertStringNotContainsString($berto->id, $response);
        $this->assertStringNotContainsString('berto', $response);

        $list->delete();
        $this->assertNull($this->subject(KudosTransaction::REASON_LIST_LIKED));
    }

    public function test_una_conexion_enlaza_a_la_persona_y_sin_perfil_publico_solo_la_nombra(): void
    {
        $berto = $this->person('berto');
        $this->connected($this->ana, $berto);
        $this->assertSame(['type' => 'user', 'name' => 'berto', 'username' => 'berto'], $this->subject(KudosTransaction::REASON_CONNECTION));

        $berto->profile->update(['is_public' => false]);
        $this->assertSame(['type' => 'user', 'name' => 'berto', 'username' => null], $this->subject(KudosTransaction::REASON_CONNECTION));
    }

    /** @return array<string, array{callable(self, User, User): mixed}> */
    public static function unreachable(): array
    {
        return [
            'conexión rota' => [fn (self $test, User $ana, User $berto) => app(ConnectionService::class)->disconnect($berto, $ana)],
            'bloqueo' => [fn (self $test, User $ana, User $berto) => $test->as($berto)->postJson("/api/profile/blocks/{$ana->id}")->assertOk()],
            'cuenta suspendida' => [fn (self $test, User $ana, User $berto) => $berto->ban(true, null, 'Spam', $ana->id)],
            'cuenta borrada' => [fn (self $test, User $ana, User $berto) => $berto->delete()],
        ];
    }

    #[DataProvider('unreachable')]
    public function test_una_conexion_que_ya_no_se_ve_no_dice_con_quien_era(callable $makeUnreachable): void
    {
        $berto = $this->person('berto');
        $this->connected($this->ana, $berto);

        $makeUnreachable($this, $this->ana, $berto);

        $this->assertNull($this->subject(KudosTransaction::REASON_CONNECTION));
        $this->assertStringNotContainsString($berto->id, $this->getJson('/api/profile/kudos')->getContent());
    }

    public function test_una_propuesta_aceptada_enlaza_el_titulo_que_salio_de_ella(): void
    {
        $proposal = Proposal::factory()->create(['creator_id' => $this->ana->id, 'category_id' => $this->createCategory()->id]);
        $this->actingAsAdmin();
        $this->patchJson("/api/admin/proposals/{$proposal->id}/review", ['status' => 'accepted'])->assertOk();

        $item = Item::sole();
        $item->update(['name' => 'Otro nombre', 'category_id' => $this->createCategory('series', 'Series')->id]);
        $this->assertSame(
            ['type' => 'item', 'id' => $item->id, 'name' => 'Otro nombre', 'category_slug' => 'series'],
            $this->subject(KudosTransaction::REASON_PROPOSAL),
        );

        $item->update(['status' => Item::STATUS_INACTIVE]);
        $this->assertNull($this->subject(KudosTransaction::REASON_PROPOSAL));
    }

    public function test_mas_movimientos_no_son_mas_consultas(): void
    {
        $category = $this->createCategory();
        $earn = function (string $username) use ($category) {
            $this->connected($this->ana, $this->person($username));
            $this->kudos->processReview($this->ana, $this->createItem($category)->id);
            $this->kudos->processListPublished(UserList::factory()->for($this->ana)->public()->create());
        };
        $request = fn () => $this->as($this->ana)->getJson('/api/profile/kudos')->assertOk();

        $earn('berto');
        $queries = $this->countQueries($request);
        $earn('carla');

        $this->assertSame($queries, $this->countQueries($request));
    }

    public function test_las_recompensas_salen_de_la_configuracion(): void
    {
        config(['kudos.voting.reward' => 3, 'kudos.rewards.rating_milestones' => [20 => 70, 40 => 90]]);

        $rewards = collect($this->rewards())->keyBy('reason');

        $this->assertCount(12, $rewards);
        $this->assertSame([
            'reason' => 'vote_first_time_item', 'name' => 'Valora un título', 'description' => 'La primera vez que le pones nota.',
            'kudos_amount' => 3, 'max_kudos_amount' => null, 'progress' => null,
        ], $rewards['vote_first_time_item']);
        $this->assertSame([70, 90], [$rewards['rating_milestone']['kudos_amount'], $rewards['rating_milestone']['max_kudos_amount']]);
        $this->assertSame([10, 1000], [$rewards['daily_login_streak']['kudos_amount'], $rewards['daily_login_streak']['max_kudos_amount']]);
    }

    public function test_marca_las_recompensas_limitadas_que_ya_se_han_ganado(): void
    {
        $category = $this->createCategory();
        $this->createCategory('series', 'Series');
        $this->ana->profile->update(['avatar' => null]);

        foreach (['first_rating_in_category' => 2, 'list_published' => 5, 'profile_completed' => 1, 'first_import_completed' => 1] as $reason => $goal) {
            $this->assertSame(['current' => 0, 'goal' => $goal], $this->progress($reason));
        }

        $item = $this->createItem($category);
        Vote::factory()->byUser($this->ana)->forItem($item)->rated(80)->create();
        $this->kudos->processRating($this->ana, $item->id, fromWishlist: false);
        $this->kudos->processListPublished(UserList::factory()->for($this->ana)->public()->create(['items_count' => 5]));
        $this->kudos->processProfileCompleted($this->ana);
        $this->kudos->processFirstImport($this->ana);

        foreach (['first_rating_in_category' => 2, 'list_published' => 5, 'profile_completed' => 1, 'first_import_completed' => 1] as $reason => $goal) {
            $this->assertSame(['current' => 1, 'goal' => $goal], $this->progress($reason));
        }
    }

    public function test_marca_tambien_las_que_ya_no_puede_ganar_por_lo_que_hizo_antes_de_que_existieran(): void
    {
        $this->ana->profile->update(['avatar' => 'avatars/foto.webp', 'biography' => 'Cinéfila']);
        Vote::factory()->byUser($this->ana)->forItem($this->createItem($this->createCategory()))->rated(80)->create(['imported_at' => now()]);
        VoteImport::query()->create([
            'user_id' => $this->ana->id, 'source' => 'letterboxd', 'status' => VoteImport::STATUS_COMPLETED, 'scale' => 5, 'max_rating' => 5, 'summary' => ['imported' => 1],
        ]);

        foreach (['first_rating_in_category', 'profile_completed', 'first_import_completed'] as $reason) {
            $this->assertSame(['current' => 1, 'goal' => 1], $this->progress($reason));
        }
        $this->assertDatabaseCount('kudos_transactions', 0);
    }

    public function test_dice_cuanto_falta_para_el_siguiente_hito(): void
    {
        config(['kudos.rewards.rating_milestones' => [2 => 50, 3 => 100]]);
        $category = $this->createCategory();
        $rate = fn () => Vote::factory()->byUser($this->ana)->forItem($this->createItem($category))->rated(80)->create();
        $next = fn () => $this->as($this->ana)->getJson('/api/profile/kudos/rewards')->assertOk()->json('data.next_milestone');
        Vote::factory()->byUser($this->ana)->forItem($this->createItem($category))->want()->create();

        $rate();
        $this->assertSame(['current' => 1, 'goal' => 2, 'kudos_amount' => 50], $next());
        $rate();
        $this->assertSame(['current' => 2, 'goal' => 3, 'kudos_amount' => 100], $next());
        $rate();
        $this->assertNull($next());
    }
}

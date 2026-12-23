<?php

namespace Tests\Feature\Follows;

use App\Models\Item;
use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Página «Siguiendo»: GET /api/activity y sus propuestas. «Ana» mira y sigue a «Berto».
 */
class ActivityTest extends TestCase
{
    use CreatesItems, InteractsWithUsers, RefreshDatabase;

    private User $ana;

    private User $berto;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->publicUser('ana');
        $this->berto = $this->publicUser('berto');
        $this->ana->following()->attach($this->berto);
        $this->item = $this->createItem($this->createCategory(), ['name' => 'Dune']);
        Sanctum::actingAs($this->ana);
    }

    private function publicUser(string $username): User
    {
        $user = User::factory()->create(['username' => $username]);
        $user->profile->update(['is_public' => true]);

        return $user;
    }

    private function rate(User $user, Item $item, array $attrs = []): Vote
    {
        return Vote::factory()->forItem($item)->byUser($user)->rated(8)->create($attrs);
    }

    public function test_muestra_por_fecha_valoraciones_resenas_y_listas_publicas_nuevas(): void
    {
        $vote = $this->rate($this->berto, $this->item, ['updated_at' => now()->subHours(3)]);
        $review = ItemComment::factory()->create([
            'item_id' => $this->item->id, 'user_id' => $this->berto->id, 'vote_id' => $vote->id,
            'content' => 'Una maravilla', 'created_at' => now()->subHours(2),
        ]);
        $list = UserList::factory()->create(['user_id' => $this->berto->id, 'visibility' => 'public', 'title' => 'Desiertos']);
        $this->rate($this->publicUser('carla'), $this->item);

        $response = $this->getJson('/api/activity')->assertOk();

        $this->assertSame([$list->id, $review->id, $vote->id], $response->json('data.*.id'));
        $this->assertSame(['list', 'review', 'rating'], $response->json('data.*.type'));
        $response->assertJsonPath('data.0.list.title', 'Desiertos')
            ->assertJsonPath('data.1.content', 'Una maravilla')
            ->assertJsonPath('data.1.rating', 80)
            ->assertJsonPath('data.2.item.name', 'Dune')
            ->assertJsonPath('data.2.rating', 80)
            ->assertJsonPath('data.2.user.username', 'berto')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_no_muestra_lo_que_no_ensena_el_perfil_publico(): void
    {
        $category = $this->item->category;
        $this->rate($this->berto, $this->item, ['imported_at' => now()]);
        foreach ([Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED] as $type) {
            Vote::factory()->forItem($this->createItem($category))->byUser($this->berto)->create(['type' => $type, 'score' => null]);
        }
        $vote = $this->rate($this->berto, $this->createItem($category, ['status' => 'inactive']));
        $comment = ['item_id' => $this->item->id, 'user_id' => $this->berto->id];
        ItemComment::factory()->create($comment);
        ItemComment::factory()->create([...$comment, 'vote_id' => $vote->id, 'is_hidden' => true]);
        UserList::factory()->create(['user_id' => $this->berto->id, 'visibility' => 'unlisted']);
        UserList::factory()->create(['user_id' => $this->berto->id, 'visibility' => 'private']);

        $this->getJson('/api/activity')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_valorar_un_titulo_de_la_wishlist_sale_con_la_fecha_de_la_nota(): void
    {
        $wanted = Vote::factory()->forItem($this->item)->byUser($this->berto)
            ->create(['type' => Vote::TYPE_WANT, 'score' => null, 'created_at' => now()->subYear(), 'updated_at' => now()->subYear()]);
        $yesterday = $this->rate($this->berto, $this->createItem($this->item->category), ['updated_at' => now()->subDay()]);

        $wanted->update(['type' => Vote::TYPE_VOTE, 'rating' => 90]);

        $this->assertSame([$wanted->id, $yesterday->id], $this->getJson('/api/activity')->json('data.*.id'));
    }

    public function test_una_lista_sale_con_la_fecha_en_que_se_publica_por_primera_vez(): void
    {
        $list = UserList::factory()->create(['user_id' => $this->berto->id, 'visibility' => 'private', 'created_at' => now()->subMonth()]);

        $this->freezeSecond(function () use ($list) {
            $list->update(['visibility' => 'public']);
            $this->getJson('/api/activity')->assertJsonPath('data.0.happened_at', now()->toIso8601String());
        });

        $published = $list->fresh()->published_at;
        $this->travel(1)->days();
        $list->update(['visibility' => 'private']);
        $list->update(['visibility' => 'public']);
        $this->assertEquals($published, $list->fresh()->published_at);
    }

    /**
     * @return array<string, array{callable(User, User): mixed, callable(User, User): mixed}>
     */
    public static function hiddenProfiles(): array
    {
        return [
            'privado' => [
                fn (User $berto) => $berto->profile->update(['is_public' => false]),
                fn (User $berto) => $berto->profile->update(['is_public' => true]),
            ],
            'suspendido' => [
                fn (User $berto, User $ana) => $berto->ban(true, null, 'Spam', $ana->id),
                fn (User $berto) => $berto->unban(),
            ],
            'bloqueado por quien sigue' => [
                fn (User $berto, User $ana) => $ana->blockedUsers()->attach($berto),
                fn (User $berto, User $ana) => $ana->blockedUsers()->detach($berto),
            ],
            'bloquea a quien sigue' => [
                fn (User $berto, User $ana) => $berto->blockedUsers()->attach($ana),
                fn (User $berto, User $ana) => $berto->blockedUsers()->detach($ana),
            ],
        ];
    }

    #[DataProvider('hiddenProfiles')]
    public function test_la_actividad_desaparece_al_momento_y_vuelve_con_el_perfil(callable $hide, callable $show): void
    {
        $this->rate($this->berto, $this->item);
        $this->getJson('/api/activity')->assertJsonCount(1, 'data');

        $hide($this->berto, $this->ana);
        $this->getJson('/api/activity')->assertJsonCount(0, 'data');

        $show($this->berto, $this->ana);
        $this->getJson('/api/activity')->assertJsonCount(1, 'data');
    }

    public function test_el_cursor_recorre_todo_sin_repetir_ni_saltarse_nada_con_la_misma_fecha(): void
    {
        config(['kudos.follows.activity_per_page' => 2]);
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[] = $this->rate($this->berto, $this->createItem($this->item->category), ['updated_at' => '2026-12-01 10:00:00'])->id;
        }

        $seen = [];
        $cursor = null;
        do {
            $page = $this->getJson('/api/activity'.($cursor === null ? '' : "?cursor={$cursor}"))->assertOk();
            $seen = [...$seen, ...$page->json('data.*.id')];
            $cursor = $page->json('meta.next_cursor');
        } while ($cursor !== null);

        rsort($ids);
        $this->assertSame($ids, $seen);
    }

    public function test_un_cursor_manipulado_da_422(): void
    {
        $fake = (new Cursor(['happened_at' => 'ayer', 'id' => '1']))->encode();

        foreach (['basura', $fake] as $cursor) {
            $this->getJson("/api/activity?cursor={$cursor}")->assertUnprocessable();
        }
    }

    public function test_propone_perfiles_publicos_afines_que_aun_no_sigue(): void
    {
        $affine = function (User $user, int $percentage): void {
            DB::table('user_affinities')->insert([
                'user_id' => $this->ana->id, 'affine_user_id' => $user->id, 'percentage' => $percentage, 'common' => 5, 'calculated_at' => now(),
            ]);
        };
        $affine($this->berto, 99);
        $affine($this->publicUser('carla'), 70);
        $affine($this->publicUser('dario'), 90);
        $private = $this->publicUser('elena');
        $private->profile->update(['is_public' => false]);
        $affine($private, 95);
        $dismissed = $this->publicUser('fran');
        $this->ana->dismissedSoulmates()->attach($dismissed);
        $affine($dismissed, 95);

        $response = $this->getJson('/api/activity/suggestions')->assertOk()->assertJsonMissingPath('data.0.percentage');

        $this->assertSame(['dario', 'carla'], $response->json('data.*.username'));
    }
}

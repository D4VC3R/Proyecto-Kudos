<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use App\Services\Account\KudosService;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesLists;
use Tests\TestCase;

/**
 * Recompensas distintas de la del voto (VoteKudosTest). La de conectar está también en ConnectionTest y la de
 * importar, en VoteImportApiTest.
 */
class KudosRewardsTest extends TestCase
{
    use CreatesItems, CreatesLists, RefreshDatabase;

    /** Lista de la persona con los títulos indicados. */
    private function listWithItems(User $owner, int $items, string $visibility = UserList::VISIBILITY_PRIVATE): UserList
    {
        $category = $this->createCategory();
        $list = UserList::factory()->for($owner)->create(['visibility' => $visibility]);
        foreach (range(1, $items) as $position) {
            $this->addEntry($list, $this->createItem($category), $position);
        }

        return $list;
    }

    /** Valoraciones importadas en una categoría. */
    private function importedRatings(User $user, int $count, string $category = 'peliculas'): void
    {
        $categoryId = $this->createCategory($category, $category)->id;
        Item::factory()->count($count)->create(['category_id' => $categoryId])
            ->each(fn (Item $item) => Vote::factory()->byUser($user)->forItem($item)->rated(70)->create(['imported_at' => now()]));
    }

    private function totalKudos(User $user): int
    {
        return $user->fresh()->total_kudos;
    }

    /** @return array<string, array{string, Closure}> Motivo y la acción que lo da. */
    public static function rewards(): array
    {
        $rate = fn (KudosService $kudos, User $user, User $other, UserList $list, Item $item) => $kudos->processRating($user, $item->id, fromWishlist: true);

        return [
            'voto' => [KudosTransaction::REASON_VOTE, $rate],
            'wishlist' => [KudosTransaction::REASON_WISHLIST_RATED, $rate],
            'categoría' => [KudosTransaction::REASON_CATEGORY, $rate],
            'hito' => [KudosTransaction::REASON_MILESTONE, $rate],
            'reseña' => [KudosTransaction::REASON_REVIEW, fn (KudosService $kudos, User $user, User $other, UserList $list, Item $item) => $kudos->processReview($user, $item->id)],
            'importación' => [KudosTransaction::REASON_IMPORT, fn (KudosService $kudos, User $user) => $kudos->processFirstImport($user)],
            'perfil' => [KudosTransaction::REASON_PROFILE, fn (KudosService $kudos, User $user) => $kudos->processProfileCompleted($user)],
            'lista' => [KudosTransaction::REASON_LIST_PUBLISHED, fn (KudosService $kudos, User $user, User $other, UserList $list) => $kudos->processListPublished($list)],
            'me gusta' => [KudosTransaction::REASON_LIST_LIKED, fn (KudosService $kudos, User $user, User $other, UserList $list) => $kudos->processListLiked($user, $list->id, $other->id)],
            'conexión' => [KudosTransaction::REASON_CONNECTION, fn (KudosService $kudos, User $user, User $other) => $kudos->processConnection($user, $other)],
        ];
    }

    #[DataProvider('rewards')]
    public function test_cada_recompensa_se_da_una_sola_vez_aunque_lleguen_dos_peticiones_a_la_vez(string $reason, Closure $action): void
    {
        config(['kudos.rewards.rating_milestones' => [1 => 50]]);
        $user = $this->actingAsUser();
        $list = $this->listWithItems($user, 1);
        $item = Item::sole();
        Vote::factory()->byUser($user)->forItem($item)->rated(80)->create();
        $other = User::factory()->create();
        $run = fn () => $action(app(KudosService::class), $user, $other, $list, $item);

        // La otra petición termina cuando esta ya iba a guardar sus kudos.
        $raced = false;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection) use (&$raced, $run) {
            if (! $raced && str_starts_with($sql, 'insert into "kudos_transactions"')) {
                $raced = true;
                $run();
            }
        });

        $run();
        $run();

        $this->assertTrue($raced);
        $this->assertSame(1, KudosTransaction::where('user_id', $user->id)->where('reason', $reason)->count());
        $this->artisan('kudos:audit-consistency')->expectsOutputToContain('Desajustes detectados: 0')->assertSuccessful();
        $this->assertContains($reason, $this->getJson('/api/profile/export')->assertOk()->json('data.kudos_transactions.*.reason'));
    }

    public function test_valorar_un_titulo_de_la_wishlist_en_una_categoria_nueva_dice_cada_recompensa(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();
        $vote = Vote::factory()->byUser($user)->forItem($this->createItem($category))->want()->create();

        $this->putJson("/api/votes/{$vote->id}", ['type' => 'vote', 'rating' => 80])
            ->assertOk()
            ->assertJsonPath('meta.kudos_awarded', 57)
            ->assertJsonPath('meta.total_kudos', 57)
            ->assertJsonPath('meta.kudos_rewards', [
                ['reason' => 'vote_first_time_item', 'label' => 'Título valorado', 'kudos_amount' => 2],
                ['reason' => 'wishlist_item_rated', 'label' => 'Título de tu wishlist', 'kudos_amount' => 5],
                ['reason' => 'first_rating_in_category', 'label' => 'Primera valoración en Películas', 'kudos_amount' => 50],
            ]);

        foreach ([[$category, 2], [$this->createCategory('series', 'Series'), 52]] as [$ratedCategory, $expected]) {
            $this->postJson('/api/votes', ['item_id' => $this->createItem($ratedCategory)->id, 'type' => 'vote', 'rating' => 80])
                ->assertCreated()
                ->assertJsonPath('meta.kudos_awarded', $expected);
        }
    }

    public function test_quien_ya_habia_alcanzado_hitos_los_recibe_con_su_siguiente_valoracion(): void
    {
        $user = $this->actingAsUser();
        $this->importedRatings($user, 49);

        $this->postJson('/api/votes', ['item_id' => $this->createItem(Item::first()->category)->id, 'type' => 'vote', 'rating' => 80])
            ->assertCreated()
            ->assertJsonPath('meta.kudos_rewards', [
                ['reason' => 'vote_first_time_item', 'label' => 'Título valorado', 'kudos_amount' => 2],
                ['reason' => 'rating_milestone', 'label' => 'Hito de 10 valoraciones', 'kudos_amount' => 50],
                ['reason' => 'rating_milestone', 'label' => 'Hito de 50 valoraciones', 'kudos_amount' => 100],
            ]);
    }

    public function test_una_resena_da_kudos_y_un_comentario_no(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        Vote::factory()->byUser($user)->forItem($item)->rated(80)->create();

        $this->postJson("/api/items/{$item->id}/comments", ['content' => 'Un comentario cualquiera.'])
            ->assertCreated()
            ->assertJsonPath('meta.kudos_rewards', []);
        $this->postJson("/api/items/{$item->id}/comments", ['content' => 'Una reseña de verdad.', 'is_review' => true])
            ->assertCreated()
            ->assertJsonPath('meta.kudos_rewards', [['reason' => 'review_written', 'label' => 'Reseña publicada', 'kudos_amount' => 20]])
            ->assertJsonPath('meta.total_kudos', 20);
    }

    public function test_completar_el_perfil_da_kudos_al_tener_foto_y_biografia(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAsUser()->profile->update(['avatar' => null, 'biography' => null]);

        $this->putJson('/api/profile', ['biography' => 'Cinéfila'])
            ->assertOk()
            ->assertJsonPath('meta.kudos_rewards', []);
        $this->putJson('/api/profile', ['avatar' => UploadedFile::fake()->image('a.png', 300, 200)])
            ->assertOk()
            ->assertJsonPath('meta.kudos_rewards', [['reason' => 'profile_completed', 'label' => 'Perfil completo', 'kudos_amount' => 100]])
            ->assertJsonPath('data.total_kudos', 100);
    }

    public function test_editar_un_perfil_que_ya_estaba_completo_no_da_kudos(): void
    {
        $user = $this->actingAsUser();
        $user->profile->update(['avatar' => 'avatars/foto.webp', 'biography' => 'Cinéfila']);

        $this->putJson('/api/profile', ['biography' => 'Seriéfila'])->assertOk()->assertJsonPath('meta.kudos_awarded', 0);
    }

    #[TestWith([5, UserList::VISIBILITY_PUBLIC, 50])]
    #[TestWith([4, UserList::VISIBILITY_PUBLIC, 0], 'con pocos títulos')]
    #[TestWith([5, UserList::VISIBILITY_UNLISTED, 0], 'no listada')]
    public function test_publicar_una_lista_da_kudos_con_cinco_titulos(int $items, string $visibility, int $expected): void
    {
        $list = $this->listWithItems($this->actingAsUser(), $items);

        $this->putJson("/api/profile/lists/{$list->id}", ['visibility' => $visibility])
            ->assertOk()
            ->assertJsonPath('meta.kudos_awarded', $expected)
            ->assertJsonPath('meta.total_kudos', $expected);
    }

    #[TestWith([4, UserList::VISIBILITY_PUBLIC, 50], 'llega a cinco')]
    #[TestWith([4, UserList::VISIBILITY_PRIVATE, 0], 'privada')]
    #[TestWith([5, UserList::VISIBILITY_PUBLIC, 0], 'ya los tenía')]
    public function test_una_lista_publica_da_kudos_al_llegar_a_cinco_titulos(int $items, string $visibility, int $expected): void
    {
        $list = $this->listWithItems($this->actingAsUser(), $items, $visibility);

        $this->postJson("/api/profile/lists/{$list->id}/items", ['item_id' => $this->createItem(Item::first()->category)->id])
            ->assertCreated()
            ->assertJsonPath('meta.kudos_awarded', $expected);
    }

    public function test_solo_dan_kudos_las_cinco_primeras_listas_aunque_se_borren(): void
    {
        $user = $this->actingAsUser();
        $kudos = app(KudosService::class);

        foreach ([1, 1, 1, 1, 1, 0] as $expected) {
            $list = UserList::factory()->for($user)->public()->create();
            $this->assertCount($expected, $kudos->processListPublished($list));
            $list->delete();
        }
    }

    public function test_un_me_gusta_da_kudos_al_dueno_de_la_lista_una_vez_por_persona(): void
    {
        $owner = User::factory()->create();
        $list = UserList::factory()->for($owner)->public()->create();
        $like = fn () => $this->postJson("/api/lists/{$list->id}/like")->assertSuccessful();

        $this->actingAsUser();
        $like();
        $this->deleteJson("/api/lists/{$list->id}/like")->assertSuccessful();
        $like();
        $this->assertSame(5, $this->totalKudos($owner));

        $this->actingAsUser();
        $like();
        $this->assertSame(10, $this->totalKudos($owner));
    }

    public function test_un_me_gusta_a_una_lista_editorial_no_da_kudos(): void
    {
        $this->actingAsUser();
        $list = UserList::factory()->for(User::factory())->editorial()->create();

        $this->postJson("/api/lists/{$list->id}/like")->assertSuccessful();

        $this->assertDatabaseCount('kudos_transactions', 0);
    }
}

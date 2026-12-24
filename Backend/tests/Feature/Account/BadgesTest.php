<?php

namespace Tests\Feature\Account;

use App\Actions\Lists\LikeListAction;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\KudosTransaction;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\UserList;
use App\Models\Vote;
use App\Notifications\BadgeEarnedNotification;
use App\Services\Account\BadgeService;
use App\Services\Social\ConnectionService;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Insignias. Cada una se prueba con su acción: la primera vez deja a la persona a una de la meta y la segunda la
 * alcanza. Las de una importación están en VoteImportApiTest.
 */
class BadgesTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsUser();
    }

    public function test_todoterreno_con_10_valoraciones_en_cada_categoria(): void
    {
        $category = $this->createCategory('series', 'Series');
        // Las que pasan de diez en una categoría no compensan las que faltan en la otra.
        $this->ratings($this->createCategory(), 12);
        $this->ratings($category, 8);

        $this->assertEarnedTheSecondTime(UserBadge::ALL_ROUNDER, fn () => $this->rate($category));
    }

    public function test_trotamundos_con_25_destinos_valorados(): void
    {
        $category = $this->createCategory('destinos', 'Destinos');
        $this->ratings($category, 23);
        $this->ratings($this->createCategory(), 5);

        $this->assertEarnedTheSecondTime(UserBadge::GLOBETROTTER, fn () => $this->rate($category));
    }

    public function test_pluma_fina_con_10_resenas(): void
    {
        $category = $this->createCategory();
        $this->ratings($category, 8)
            ->each(fn (Vote $vote) => ItemComment::factory()->create(['user_id' => $this->user->id, 'item_id' => $vote->item_id, 'vote_id' => $vote->id]));
        // No es una reseña.
        ItemComment::factory()->create(['user_id' => $this->user->id]);

        $this->assertEarnedTheSecondTime(UserBadge::FINE_PEN, function () use ($category) {
            $item = $this->ratings($category, 1)->sole()->item;
            $this->postJson("/api/items/{$item->id}/comments", ['content' => 'Una reseña de verdad.', 'is_review' => true])->assertCreated();
        });
    }

    public function test_comisario_con_una_lista_con_10_me_gusta(): void
    {
        [$list, $other] = UserList::factory()->count(2)->public()->for($this->user)->create();
        $like = fn (UserList $list) => app(LikeListAction::class)->execute($list, User::factory()->create());
        // Los «me gusta» de listas distintas no se suman.
        $like($other);
        foreach (range(1, 8) as $ignored) {
            $like($list);
        }

        $this->assertEarnedTheSecondTime(UserBadge::CURATOR, fn () => $like($list));
    }

    public function test_cazatesoros_con_3_propuestas_aceptadas(): void
    {
        $this->user->forceFill(['creations_accepted' => 1])->save();
        $category = $this->createCategory();
        $this->actingAsAdmin();

        $this->assertEarnedTheSecondTime(UserBadge::TREASURE_HUNTER, function () use ($category) {
            $proposal = Proposal::factory()->create(['creator_id' => $this->user->id, 'category_id' => $category->id]);
            $this->patchJson("/api/admin/proposals/{$proposal->id}/review", ['status' => 'accepted'])->assertOk();
        });
    }

    public function test_promesa_cumplida_con_20_titulos_de_la_wishlist_valorados(): void
    {
        $category = $this->createCategory();
        foreach (range(1, 18) as $number) {
            KudosTransaction::create([
                'user_id' => $this->user->id, 'kudos_amount' => 5, 'reason' => KudosTransaction::REASON_WISHLIST_RATED,
                'action_key' => "test:{$number}", 'reference_type' => Item::class, 'reference_id' => $this->user->id,
            ]);
        }

        $this->assertEarnedTheSecondTime(UserBadge::PROMISE_KEPT, function () use ($category) {
            $vote = Vote::factory()->byUser($this->user)->forItem($this->createItem($category))->want()->create();
            $this->putJson("/api/votes/{$vote->id}", ['type' => 'vote', 'rating' => 80])->assertOk();
        });
    }

    public function test_alma_gemela_con_la_primera_conexion(): void
    {
        $other = User::factory()->create();
        foreach ([$this->user, $other] as $person) {
            $person->profile->update(['soulmates_enabled' => true, 'birthdate' => '1990-01-01']);
        }
        $this->affine($this->user, $other);
        $clicks = [[$this->user, $other], [$other, $this->user]];

        // Con el interés de una sola persona todavía no hay conexión.
        $this->assertEarnedTheSecondTime(UserBadge::SOULMATE, function () use (&$clicks) {
            [$from, $to] = array_shift($clicks);
            app(ConnectionService::class)->connect($from, $to);
        });
        $this->assertSame(1, $this->noticesOf($other, UserBadge::SOULMATE));
    }

    public function test_constante_con_30_dias_de_racha(): void
    {
        $this->travelTo('2026-12-24 12:00:00');
        $this->user->forceFill(['login_streak_count' => 28, 'max_login_streak_count' => 28, 'last_login_streak_date' => '2026-12-23'])->save();

        $this->assertEarnedTheSecondTime(UserBadge::CONSTANT, function () {
            $this->postJson('/api/profile/daily-claim')->assertOk();
            $this->travel(1)->days();
        });
    }

    public function test_dos_peticiones_a_la_vez_dan_una_sola_insignia_y_un_solo_aviso(): void
    {
        $this->user->forceFill(['max_login_streak_count' => 30])->save();
        $award = fn () => app(BadgeService::class)->award($this->user, [UserBadge::CONSTANT]);

        // La otra petición termina cuando esta ya iba a guardar la insignia.
        $raced = false;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection) use (&$raced, $award) {
            if (! $raced && str_starts_with($sql, 'insert into "user_badges"')) {
                $raced = true;
                $award();
            }
        });

        $this->assertSame(0, $award());

        $this->assertTrue($raced);
        $this->assertSame(1, $this->user->badges()->count());
        $this->assertSame(1, $this->noticesOf($this->user, UserBadge::CONSTANT));
    }

    public function test_el_perfil_propio_trae_todas_y_el_publico_solo_las_ganadas(): void
    {
        $this->travelTo('2026-12-24 12:00:00');
        $this->user->forceFill(['max_login_streak_count' => 30, 'creations_accepted' => 2])->save();
        $this->user->profile->update(['is_public' => true]);
        $this->ratings($this->createCategory(), 12);
        $this->createCategory('series', 'Series');
        app(BadgeService::class)->award($this->user, [UserBadge::CONSTANT]);
        $constant = ['key' => 'constant', 'name' => 'Constante', 'description' => 'Entra 30 días seguidos.'];

        $badges = $this->getJson('/api/profile')->assertOk()->json('data.badges');

        $this->assertSame(array_keys(config('kudos.badges')), array_column($badges, 'key'));
        $badges = array_column($badges, null, 'key');
        $this->assertSame([...$constant, 'earned_at' => '2026-12-24T12:00:00+00:00', 'progress' => null], $badges['constant']);
        $this->assertNull($badges['treasure_hunter']['earned_at']);
        $this->assertSame(['current' => 2, 'goal' => 3], $badges['treasure_hunter']['progress']);
        $this->assertSame(['current' => 10, 'goal' => 20], $badges['all_rounder']['progress']);

        // Sin la fecha, que diría quién ha conectado con quién.
        $this->getJson("/api/users/{$this->user->username}")->assertOk()->assertJsonPath('data.badges', [$constant]);
    }

    public function test_el_comando_da_las_ya_merecidas_sin_avisar_y_se_puede_repetir(): void
    {
        $this->user->forceFill(['max_login_streak_count' => 30, 'creations_accepted' => 3])->save();
        User::factory()->create(['max_login_streak_count' => 29]);

        $this->artisan('kudos:award-badges')->expectsOutput('Insignias concedidas: 2')->assertSuccessful();
        $this->artisan('kudos:award-badges')->expectsOutput('Insignias concedidas: 0')->assertSuccessful();

        $this->assertEqualsCanonicalizing([UserBadge::CONSTANT, UserBadge::TREASURE_HUNTER], $this->user->badges()->pluck('badge')->all());
        $this->assertDatabaseCount('user_badges', 2);
        $this->assertDatabaseCount('notifications', 0);
    }

    private function assertEarnedTheSecondTime(string $badge, Closure $act): void
    {
        $act();
        $this->assertFalse($this->user->badges()->where('badge', $badge)->exists());

        $act();
        $this->assertTrue($this->user->badges()->where('badge', $badge)->exists());
        $this->assertSame(1, $this->noticesOf($this->user, $badge));
    }

    private function noticesOf(User $user, string $badge): int
    {
        return $user->notifications()->where('type', BadgeEarnedNotification::class)->get()->where('data.badge', $badge)->count();
    }

    /** Valoraciones ya guardadas, sin pasar por la API. */
    private function ratings(Category $category, int $count): Collection
    {
        return collect(range(1, $count))
            ->map(fn () => Vote::factory()->byUser($this->user)->forItem($this->createItem($category))->rated(70)->create());
    }

    private function rate(Category $category): void
    {
        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => 80])->assertCreated();
    }
}

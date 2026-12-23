<?php

namespace Tests\Feature\Social;

use App\Actions\Lists\LikeListAction;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use App\Notifications\CommentRepliedNotification;
use App\Notifications\ListLikedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Bloqueo entre personas: /api/profile/blocks y lo que deja de verse, en los dos sentidos.
 * En los tests con proveedor, «Ana» mira y «Berto» es el autor: cambia quién bloqueó a quién.
 */
class UserBlockTest extends TestCase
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
        $this->item = $this->createItem($this->createCategory());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function directions(): array
    {
        return ['mira quien bloqueó' => [true], 'mira la persona bloqueada' => [false]];
    }

    private function publicUser(string $username): User
    {
        $user = User::factory()->create();
        $user->forceFill(['username' => $username])->save();
        $user->profile->update(['is_public' => true]);

        return $user;
    }

    /** Bloquea por la API y deja la sesión de Ana iniciada. */
    private function block(bool $viewerBlocks): void
    {
        [$blocker, $blocked] = $viewerBlocks ? [$this->ana, $this->berto] : [$this->berto, $this->ana];

        Sanctum::actingAs($blocker);
        $this->postJson("/api/profile/blocks/{$blocked->id}")->assertOk();
        Sanctum::actingAs($this->ana);
    }

    private function comment(User $author, ?ItemComment $parent = null, array $attrs = []): ItemComment
    {
        return ItemComment::factory()->create([
            'item_id' => $this->item->id, 'user_id' => $author->id, 'parent_id' => $parent?->id, ...$attrs,
        ]);
    }

    private function listOf(User $owner): UserList
    {
        return UserList::factory()->create(['user_id' => $owner->id, 'visibility' => UserList::VISIBILITY_PUBLIC]);
    }

    public function test_bloquear_y_desbloquear_es_idempotente_y_la_lista_solo_trae_los_bloqueos_propios(): void
    {
        $this->publicUser('carla')->blockedUsers()->attach($this->ana);
        Sanctum::actingAs($this->ana);

        $this->postJson("/api/profile/blocks/{$this->berto->id}")->assertOk();
        $this->postJson("/api/profile/blocks/{$this->berto->id}")->assertOk();
        $this->getJson('/api/profile/blocks')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->berto->id)
            ->assertJsonPath('data.0.name', 'berto')
            ->assertJsonStructure(['data' => [['avatar', 'blocked_at']]]);

        $this->deleteJson("/api/profile/blocks/{$this->berto->id}")->assertOk();
        $this->deleteJson("/api/profile/blocks/{$this->berto->id}")->assertOk();
        $this->getJson('/api/profile/blocks')->assertJsonCount(0, 'data');
        $this->getJson('/api/users/berto')->assertOk();
    }

    public function test_los_bloqueos_exigen_sesion(): void
    {
        $this->getJson('/api/profile/blocks')->assertUnauthorized();
        $this->postJson("/api/profile/blocks/{$this->berto->id}")->assertUnauthorized();
        $this->deleteJson("/api/profile/blocks/{$this->berto->id}")->assertUnauthorized();
    }

    public function test_no_se_puede_bloquear_a_uno_mismo_ni_a_la_administracion_y_la_administracion_no_bloquea(): void
    {
        $admin = $this->actingAsAdmin();
        $this->postJson("/api/profile/blocks/{$this->ana->id}")->assertForbidden();

        Sanctum::actingAs($this->ana);
        $this->postJson("/api/profile/blocks/{$this->ana->id}")
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'No puedes bloquearte a ti mismo.');
        $this->postJson("/api/profile/blocks/{$admin->id}")
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'No puedes bloquear a la administración.');

        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_desbloquear_no_quita_el_bloqueo_de_la_otra_persona(): void
    {
        $this->berto->blockedUsers()->attach($this->ana);
        $this->block(viewerBlocks: true);

        $this->deleteJson("/api/profile/blocks/{$this->berto->id}")->assertOk();

        $this->getJson('/api/users/berto')->assertNotFound();
    }

    #[DataProvider('directions')]
    public function test_el_perfil_responde_como_uno_que_no_existe(bool $viewerBlocks): void
    {
        $this->block($viewerBlocks);

        $blocked = $this->getJson('/api/users/berto')->assertNotFound();
        $this->assertSame($this->getJson('/api/users/nadie')->json(), $blocked->json());

        // Una caché compartida no puede guardar lo que ve una persona y enseñárselo a otra.
        $this->assertStringContainsString('private', $blocked->headers->get('Cache-Control'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/users/berto')->assertOk();
    }

    #[DataProvider('directions')]
    public function test_las_listas_responden_como_si_no_existieran_y_no_cambian_sus_me_gusta(bool $viewerBlocks): void
    {
        $list = $this->listOf($this->berto);
        app(LikeListAction::class)->execute($list, $this->ana);
        $this->block($viewerBlocks);

        $blocked = $this->getJson("/api/lists/{$list->slug}")->assertNotFound();
        $this->assertSame($this->getJson('/api/lists/no-existe')->json(), $blocked->json());
        $this->postJson("/api/lists/{$list->id}/like")->assertNotFound();
        $this->deleteJson("/api/lists/{$list->id}/like")->assertNotFound();

        $this->assertSame(1, $list->fresh()->likes_count);
    }

    #[DataProvider('directions')]
    public function test_los_comentarios_las_resenas_y_las_respuestas_no_se_ven(bool $viewerBlocks): void
    {
        $vote = Vote::factory()->forItem($this->item)->byUser($this->berto)->rated(8)->create();
        $this->comment($this->berto, attrs: ['vote_id' => $vote->id]);
        $own = $this->comment($this->ana);
        $this->comment($this->berto, $own);
        $anonymized = $this->comment($this->ana, attrs: ItemComment::ANONYMIZED_ATTRIBUTES);
        $this->block($viewerBlocks);

        $response = $this->getJson("/api/items/{$this->item->id}/comments")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['name' => 'berto']);

        $this->assertEqualsCanonicalizing([$own->id, $anonymized->id], $response->json('data.*.id'));
        $this->assertSame([[], []], $response->json('data.*.replies'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/items/{$this->item->id}/comments")->assertJsonCount(3, 'data');
    }

    #[DataProvider('directions')]
    public function test_un_comentario_con_respuestas_de_otros_queda_como_el_de_una_cuenta_borrada(bool $viewerBlocks): void
    {
        $vote = Vote::factory()->forItem($this->item)->byUser($this->berto)->rated(8)->create();
        $parent = $this->comment($this->berto, attrs: ['vote_id' => $vote->id]);
        $this->comment($this->berto, $parent);
        $reply = $this->comment(User::factory()->create(), $parent);
        // Solo con respuestas que no se ven no hay hilo que conservar.
        $this->comment(User::factory()->create(), $this->comment($this->berto), ['is_hidden' => true]);
        $this->block($viewerBlocks);

        $this->getJson("/api/items/{$this->item->id}/comments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.content', '[comentario eliminado]')
            ->assertJsonPath('data.0.user', ['id' => null, 'name' => null, 'username' => null, 'avatar' => null])
            ->assertJsonPath('data.0.is_review', false)
            ->assertJsonPath('data.0.score', null)
            ->assertJsonCount(1, 'data.0.replies')
            ->assertJsonPath('data.0.replies.0.id', $reply->id);

        $this->assertSame($this->berto->id, $parent->fresh()->user_id);
    }

    #[DataProvider('directions')]
    public function test_no_se_puede_responder_y_el_error_es_el_de_un_comentario_que_no_existe(bool $viewerBlocks): void
    {
        $parent = $this->comment($this->berto);
        $this->block($viewerBlocks);

        $this->postJson("/api/items/{$this->item->id}/comments", ['content' => 'Hola', 'parent_id' => $parent->id])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'El comentario al que respondes no existe en este ítem.');

        $this->assertDatabaseCount('item_comments', 1);
    }

    public function test_responder_a_un_comentario_anonimizado_da_el_mismo_error_que_a_uno_bloqueado(): void
    {
        $parent = $this->comment($this->berto, attrs: ItemComment::ANONYMIZED_ATTRIBUTES);
        Sanctum::actingAs($this->ana);

        $this->postJson("/api/items/{$this->item->id}/comments", ['content' => 'Hola', 'parent_id' => $parent->id])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'El comentario al que respondes no existe en este ítem.');
    }

    #[DataProvider('directions')]
    public function test_el_hueco_de_una_resena_se_ordena_como_un_comentario_sin_nota(bool $viewerBlocks): void
    {
        $carla = $this->publicUser('carla');
        $review = function (User $author, int $daysAgo): ItemComment {
            $vote = Vote::factory()->forItem($this->item)->byUser($author)->rated(8)->create();

            return $this->comment($author, attrs: ['vote_id' => $vote->id, 'created_at' => now()->subDays($daysAgo)]);
        };
        $newest = $this->comment($carla, attrs: ['created_at' => now()]);
        $blocked = $review($this->berto, daysAgo: 1);
        $this->comment($carla, $blocked);
        $oldest = $this->comment($carla, attrs: ['created_at' => now()->subDays(2)]);
        $visibleReview = $review($carla, daysAgo: 3);
        $ids = fn () => $this->getJson("/api/items/{$this->item->id}/comments")->assertOk()->json('data.*.id');

        Sanctum::actingAs($this->ana);
        $this->assertSame([$blocked->id, $visibleReview->id, $newest->id, $oldest->id], $ids());

        $this->block($viewerBlocks);
        $this->assertSame([$visibleReview->id, $newest->id, $blocked->id, $oldest->id], $ids());
    }

    #[DataProvider('directions')]
    public function test_el_ranking_y_el_autor_de_la_ficha_siguen_saliendo_sin_enlace_al_perfil(bool $viewerBlocks): void
    {
        $this->item->update(['creator_id' => $this->berto->id]);
        $ranking = fn () => $this->getJson('/api/users/ranking')->assertOk()->json('data');
        $creatorPaths = [
            "/api/items/{$this->item->id}",
            "/api/categories/{$this->item->category->slug}/next-item",
        ];

        Sanctum::actingAs($this->ana);
        $expected = $ranking();
        foreach (array_keys($expected) as $page) {
            $row = array_search($this->berto->id, array_column($expected[$page], 'id'), true);
            $this->assertSame('berto', $expected[$page][$row]['username']);
            $expected[$page][$row]['username'] = null;
        }

        $this->block($viewerBlocks);

        $this->assertSame($expected, $ranking());
        foreach ($creatorPaths as $path) {
            $this->getJson($path)
                ->assertOk()
                ->assertJsonPath('data.creator', ['id' => $this->berto->id, 'name' => 'berto', 'username' => null]);
        }

        $this->app['auth']->forgetGuards();
        $this->getJson($creatorPaths[0])->assertJsonPath('data.creator.username', 'berto');
        $this->assertContains('berto', array_column($ranking()['top_page'], 'username'));
    }

    #[DataProvider('directions')]
    public function test_el_enlace_de_comparacion_responde_como_uno_que_no_existe_y_no_ordena_el_onboarding(bool $viewerBlocks): void
    {
        config(['discovery.onboarding_items' => 1]);
        $code = $this->berto->issueComparisonCode();
        $rated = $this->createItem($this->item->category);
        Vote::factory()->forItem($rated)->byUser($this->berto)->rated(8)->create();
        $onboarding = '/api/onboarding/items?categories='.$this->item->category->slug;
        $this->block($viewerBlocks);

        $blocked = $this->getJson("/api/comparisons/{$code}")->assertNotFound();
        $this->assertSame($this->getJson('/api/comparisons/noexiste')->json(), $blocked->json());
        $this->assertSame(
            $this->getJson($onboarding)->json('data.*.id'),
            $this->getJson("{$onboarding}&comparison_code={$code}")->json('data.*.id'),
        );
    }

    public function test_no_se_avisa_a_la_persona_bloqueada_y_se_borran_los_avisos_entre_los_dos(): void
    {
        $carla = $this->publicUser('carla');
        foreach ([$this->ana, $this->berto] as $recipient) {
            $other = $recipient->is($this->ana) ? $this->berto : $this->ana;
            $comment = $this->comment($recipient);
            foreach ([$other, $carla] as $author) {
                $recipient->notify(new ListLikedNotification($this->listOf($recipient), $author));
                $recipient->notify(new CommentRepliedNotification($this->comment($author, $comment)));
            }
        }

        $this->block(viewerBlocks: true);

        foreach ([$this->ana, $this->berto] as $recipient) {
            $this->assertSame(['carla', 'carla'], $recipient->notifications()->get()
                ->map(fn ($notification) => $notification->data['liker_name'] ?? $notification->data['replier_name'])->all());
        }
    }

    public function test_la_administracion_ve_a_todos_aunque_tenga_un_bloqueo_anterior(): void
    {
        $this->comment($this->berto);
        $admin = $this->actingAsAdmin();
        DB::table('user_blocks')->insert(['blocker_id' => $this->berto->id, 'blocked_id' => $admin->id]);

        $this->getJson('/api/users/berto')->assertOk();
        $this->getJson("/api/items/{$this->item->id}/comments")->assertJsonPath('data.0.user.name', 'berto');
    }

    public function test_la_exportacion_solo_incluye_los_bloqueos_que_hace_la_persona(): void
    {
        // Un nombre que no pueda salir en los datos aleatorios de Ana: su correo podría ser «carla.ruiz@…»
        $this->publicUser('carla_bloquea')->blockedUsers()->attach($this->ana);
        $this->block(viewerBlocks: true);

        $this->getJson('/api/profile/export')
            ->assertOk()
            ->assertJsonCount(1, 'data.blocked_users')
            ->assertJsonPath('data.blocked_users.0.user_id', $this->berto->id)
            ->assertJsonPath('data.blocked_users.0.username', 'berto')
            ->assertJsonStructure(['data' => ['blocked_users' => [['blocked_at']]]])
            ->assertDontSee('carla_bloquea');
    }

    public function test_al_borrar_la_cuenta_se_borran_los_bloqueos_hechos_y_recibidos(): void
    {
        $this->berto->blockedUsers()->attach($this->ana);
        $this->block(viewerBlocks: true);

        $this->deleteJson('/api/profile', ['password' => 'password'])->assertOk();

        $this->assertDatabaseCount('user_blocks', 0);
    }
}

<?php

namespace Tests\Feature\Social;

use App\Models\User;
use App\Notifications\NewFollowerNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Seguir perfiles públicos: quién puede, el aviso, los seguidores y los datos de la cuenta. «Ana» sigue a «Berto».
 */
class FollowTest extends TestCase
{
    use InteractsWithUsers, RefreshDatabase;

    private User $ana;

    private User $berto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->publicUser('ana');
        $this->berto = $this->publicUser('berto');
        Sanctum::actingAs($this->ana);
    }

    private function publicUser(string $username): User
    {
        $user = User::factory()->create(['username' => $username]);
        $user->profile->update(['is_public' => true]);

        return $user;
    }

    public function test_seguir_y_dejar_de_seguir_se_ve_en_el_perfil_publico(): void
    {
        $this->getJson('/api/users/berto')
            ->assertJsonPath('data.followers_count', 0)
            ->assertJsonPath('data.is_following', false)
            ->assertJsonPath('data.can_follow', true);

        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->getJson('/api/users/berto')
            ->assertJsonPath('data.followers_count', 1)
            ->assertJsonPath('data.is_following', true);

        $this->deleteJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->getJson('/api/users/berto')
            ->assertJsonPath('data.followers_count', 0)
            ->assertJsonPath('data.is_following', false);
    }

    public function test_seguir_avisa_una_sola_vez_por_persona(): void
    {
        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->deleteJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->publicUser('carla')->profile->update(['is_public' => false]);
        Sanctum::actingAs(User::firstWhere('username', 'carla'));
        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();

        $notifications = $this->berto->notifications()->where('type', NewFollowerNotification::class)->get();
        // De quien tiene el perfil privado no hay página que abrir.
        $this->assertEqualsCanonicalizing(
            [['ana ha empezado a seguirte.', '/u/ana'], ['carla ha empezado a seguirte.', '/u/berto']],
            $notifications->map(fn ($notification) => [$notification->data['message'], $notification->data['url']])->all(),
        );
    }

    /**
     * @return array<string, array{callable(User, User): mixed}>
     */
    public static function hiddenProfiles(): array
    {
        return [
            'privado' => [fn (User $berto) => $berto->profile->update(['is_public' => false])],
            'suspendido' => [fn (User $berto, User $ana) => $berto->ban(true, null, 'Spam', $ana->id)],
            'bloqueado por quien sigue' => [fn (User $berto, User $ana) => $ana->blockedUsers()->attach($berto)],
            'bloquea a quien sigue' => [fn (User $berto, User $ana) => $berto->blockedUsers()->attach($ana)],
        ];
    }

    #[DataProvider('hiddenProfiles')]
    public function test_un_perfil_que_no_se_ve_no_se_puede_seguir_pero_si_dejar_de_seguir(callable $hide): void
    {
        $hide($this->berto, $this->ana);

        $this->postJson("/api/follows/{$this->berto->id}")->assertNotFound();
        $this->assertDatabaseEmpty('follows');

        $this->ana->following()->attach($this->berto);
        $this->deleteJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->assertDatabaseEmpty('follows');
    }

    public function test_nadie_se_sigue_a_si_mismo(): void
    {
        $this->postJson("/api/follows/{$this->ana->id}")->assertNotFound();
        $this->getJson('/api/users/ana')->assertJsonPath('data.can_follow', false);
    }

    public function test_hay_un_maximo_de_personas_seguidas(): void
    {
        config(['kudos.follows.max_following' => 1]);
        $this->ana->following()->attach($this->berto);

        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->postJson("/api/follows/{$this->publicUser('carla')->id}")->assertUnprocessable()
            ->assertJsonPath('error.details.user.0', 'Ya sigues a 1 personas, el máximo. Deja de seguir a alguna para seguir a otra.');
        $this->assertDatabaseCount('follows', 1);
    }

    public function test_solo_el_dueno_ve_la_lista_de_seguidores_y_puede_quitar_a_alguien(): void
    {
        // Un nombre que no pueda salir en los datos aleatorios del perfil de Berto
        $this->berto->followers()->attach([$this->ana->id, $this->publicUser('carla_seguidora')->id]);
        $dario = $this->publicUser('dario');
        $dario->following()->attach($this->berto);
        $this->berto->blockedUsers()->attach($dario);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/users/berto')->assertJsonPath('data.followers_count', 2)->assertDontSee('carla_seguidora');

        Sanctum::actingAs($this->berto);
        $this->assertEqualsCanonicalizing(['ana', 'carla_seguidora'], $this->getJson('/api/profile/followers')->assertOk()->json('data.*.username'));

        $this->deleteJson("/api/profile/followers/{$this->ana->id}")->assertOk();
        $this->assertSame(['carla_seguidora'], $this->getJson('/api/profile/followers')->json('data.*.username'));
    }

    public function test_al_bloquear_se_borra_el_aviso_y_la_persona_bloqueada_no_lo_nota_en_su_exportacion(): void
    {
        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        Sanctum::actingAs($this->berto);
        $this->postJson("/api/profile/blocks/{$this->ana->id}")->assertOk();
        $this->assertSame(0, $this->berto->notifications()->count());

        Sanctum::actingAs($this->ana);
        $this->getJson('/api/profile/export')->assertJsonPath('data.following.0.username', 'berto');
    }

    public function test_la_exportacion_incluye_a_quien_sigues_y_no_quien_te_sigue(): void
    {
        $this->ana->following()->attach($this->berto);
        // Un nombre que no pueda salir en los datos aleatorios de Ana: su correo podría ser «carla.ruiz@…»
        $this->ana->followers()->attach($this->publicUser('carla_seguidora'));

        $this->getJson('/api/profile/export')
            ->assertOk()
            ->assertJsonCount(1, 'data.following')
            ->assertJsonPath('data.following.0.user_id', $this->berto->id)
            ->assertJsonStructure(['data' => ['following' => [['username', 'followed_at']]]])
            ->assertDontSee('carla_seguidora');
    }

    public function test_al_borrar_la_cuenta_se_borran_lo_seguido_los_seguidores_y_los_avisos(): void
    {
        $this->postJson("/api/follows/{$this->berto->id}")->assertOk();
        $this->ana->followers()->attach($this->berto);

        $this->deleteJson('/api/profile', ['password' => 'password'])->assertOk();

        $this->assertDatabaseEmpty('follows');
        $this->assertSame(0, $this->berto->notifications()->count());
    }
}

<?php

namespace Tests\Feature\Social;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Notifications\ConnectedNotification;
use App\Services\Social\ConnectionService;
use App\Services\Social\UserAffinityService;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Conexiones: cuándo se crean, cuándo dejan de tener efecto y qué puede saber la otra persona.
 */
class ConnectionTest extends TestCase
{
    use CreatesConversations, CreatesItems, RefreshDatabase;

    /** @var list<Item> */
    private array $items;

    private User $ana;

    private User $berto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 12:00:00');
        $category = $this->createCategory();
        $this->items = array_map(fn () => $this->createItem($category), range(1, 5));
        $this->ana = $this->voter('ana');
        $this->berto = $this->voter('berto');
        app(UserAffinityService::class)->recalculate([$this->ana->id, $this->berto->id]);
    }

    public function test_hay_conexion_cuando_las_dos_personas_pulsan_conectar_y_cada_una_recibe_un_aviso(): void
    {
        $this->connect($this->ana, $this->berto)->assertJsonPath('data.status', 'interested');
        $this->connect($this->ana, $this->berto)->assertJsonPath('data.status', 'interested');

        // A Berto no se le dice nada
        $this->assertSame(0, $this->connectionNotices($this->berto)->count());
        $this->as($this->berto)->getJson('/api/soulmates')->assertJsonPath('data.0.id', $this->ana->id)
            ->assertJsonPath('data.0.interested', false);
        $this->assertStringNotContainsString($this->ana->id, $this->getJson('/api/profile/export')->getContent());
        $this->as($this->ana)->getJson('/api/soulmates')->assertJsonPath('data.0.interested', true);

        $this->connect($this->berto, $this->ana)
            ->assertJsonPath('data.status', 'connected')
            ->assertJsonPath('meta', [
                'total_kudos' => 25,
                'kudos_awarded' => 25,
                'kudos_rewards' => [['reason' => 'connection_made', 'label' => 'Nueva conexión', 'kudos_amount' => 25]],
            ]);
        $this->connect($this->berto, $this->ana)
            ->assertJsonPath('data.status', 'connected')
            ->assertJsonPath('meta.kudos_rewards', []);

        foreach ([[$this->ana, $this->berto], [$this->berto, $this->ana]] as [$user, $other]) {
            $this->as($user)->getJson('/api/connections')->assertOk()
                ->assertExactJson([
                    'data' => [[
                        'id' => $other->id,
                        'name' => $other->username,
                        'username' => $other->username,
                        'avatar' => null,
                        'percentage' => 75,
                        'connected_at' => now()->toIso8601String(),
                    ]],
                    'meta' => ['current_page' => 1, 'per_page' => 24, 'total' => 1, 'last_page' => 1],
                ]);
            $notification = $this->connectionNotices($user)->sole();
            $this->assertSame("/u/{$other->username}", $notification->data['url']);
            $this->assertStringContainsString($other->username, $notification->data['message']);
            $this->getJson('/api/soulmates')->assertJsonPath('meta.total', 0);
        }
        $this->assertDatabaseCount('connection_interests', 0);
    }

    public function test_si_las_dos_pulsan_a_la_vez_hay_una_sola_conexion_y_un_aviso_para_cada_una(): void
    {
        // La petición de Berto se completa mientras la de Ana espera a bloquear las dos filas.
        $locks = [];
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection) use (&$locks) {
            if (str_contains($sql, 'from "users"') && str_ends_with($sql, 'for update')) {
                $locks[] = $sql;
                if (count($locks) === 1) {
                    app(ConnectionService::class)->connect($this->berto, $this->ana);
                }
            }
        });

        $this->assertSame('connected', app(ConnectionService::class)->connect($this->ana, $this->berto)['status']);

        $this->assertCount(2, $locks);
        $this->assertStringContainsString('order by "id" asc', $locks[0]);
        $this->assertDatabaseCount('connections', 1);
        $this->assertSame(1, $this->connectionNotices($this->ana)->count());
        $this->assertSame(1, $this->connectionNotices($this->berto)->count());
        $this->assertSame([25, 25], [$this->ana->fresh()->total_kudos, $this->berto->fresh()->total_kudos]);
    }

    public function test_se_puede_retirar_el_interes(): void
    {
        $this->connect($this->ana, $this->berto);
        $this->as($this->ana)->deleteJson("/api/connections/{$this->berto->id}")->assertOk();

        $this->connect($this->berto, $this->ana)->assertJsonPath('data.status', 'interested');
        $this->assertDatabaseCount('connection_breaks', 0);
    }

    public function test_no_me_interesa_retira_el_interes(): void
    {
        $this->connect($this->ana, $this->berto);
        $this->as($this->ana)->postJson("/api/soulmates/{$this->berto->id}/dismiss")->assertOk();

        $this->connect($this->berto, $this->ana)->assertJsonPath('data.status', 'interested');
    }

    public function test_quien_rompe_no_vuelve_a_salir_a_la_otra_persona_en_90_dias_y_no_se_avisa(): void
    {
        $this->connectBoth();
        $this->as($this->ana)->deleteJson("/api/connections/{$this->berto->id}")->assertOk();

        $this->assertNotConnected();
        $this->assertDatabaseMissing('notifications', ['type' => ConnectedNotification::class]);
        $this->as($this->ana)->getJson('/api/soulmates')->assertJsonPath('data.0.id', $this->berto->id);
        $this->as($this->berto)->getJson('/api/soulmates')->assertJsonPath('meta.total', 0);

        $this->travel(90)->days();
        $this->getJson('/api/soulmates')->assertJsonPath('data.0.id', $this->ana->id);
        $this->artisan('schedule:test', ['--name' => 'connection-breaks:prune'])->assertSuccessful();
        $this->assertDatabaseCount('connection_breaks', 0);
    }

    public function test_bloquear_rompe_la_conexion_y_borra_sus_avisos(): void
    {
        $this->connectBoth();
        $this->as($this->ana)->postJson("/api/profile/blocks/{$this->berto->id}")->assertOk();

        $this->assertNotConnected();
        $this->assertDatabaseMissing('notifications', ['type' => ConnectedNotification::class]);

        // Al desbloquear no vuelve, y quien bloqueó sigue sin salir a la otra persona
        $this->deleteJson("/api/profile/blocks/{$this->berto->id}")->assertOk();
        $this->assertNotConnected();
        $this->as($this->berto)->getJson('/api/soulmates')->assertJsonPath('meta.total', 0);
    }

    /**
     * @return array<string, array{callable(self): void}>
     */
    public static function unreachable(): array
    {
        return [
            'lo ha bloqueado' => [fn (self $test) => $test->as($test->berto)->postJson("/api/profile/blocks/{$test->ana->id}")->assertOk()],
            'lo ha descartado' => [fn (self $test) => $test->as($test->berto)->postJson("/api/soulmates/{$test->ana->id}/dismiss")->assertOk()],
            'no lo ha activado' => [fn (self $test) => $test->berto->profile->update(['soulmates_enabled' => false])],
            'es menor de edad' => [fn (self $test) => $test->berto->profile->update(['birthdate' => '2010-05-10'])],
            'no tiene fecha' => [fn (self $test) => $test->berto->profile->update(['birthdate' => null])],
            'está suspendida' => [fn (self $test) => $test->berto->forceFill(['is_banned' => true])->save()],
        ];
    }

    #[DataProvider('unreachable')]
    public function test_con_quien_no_se_puede_conectar_la_respuesta_es_la_de_siempre(callable $makeUnreachable): void
    {
        $other = $this->voter('carla');
        $expected = $this->connect($this->ana, $other)->getContent();

        $this->connect($this->berto, $this->ana);
        $makeUnreachable($this);

        $this->assertSame($expected, $this->connect($this->ana, $this->berto)->getContent());
        $this->assertDatabaseCount('connections', 0);
        $this->assertDatabaseMissing('notifications', ['type' => ConnectedNotification::class]);
        // Su interés queda guardado como cualquier otro: ni la exportación lo delata
        $this->assertEqualsCanonicalizing(['berto', 'carla'], $this->getJson('/api/profile/export')->json('data.connection_interests.*.username'));
    }

    public function test_que_la_bloqueen_no_le_quita_el_interes_guardado(): void
    {
        $this->connect($this->ana, $this->berto);
        $this->as($this->berto)->postJson("/api/profile/blocks/{$this->ana->id}")->assertOk();

        $this->as($this->ana)->getJson('/api/profile/export')->assertJsonPath('data.connection_interests.0.username', 'berto');
    }

    public function test_dos_menores_pueden_conectar_y_la_conexion_deja_de_tener_efecto_cuando_uno_cumple_18(): void
    {
        $this->ana->profile->update(['birthdate' => '2009-01-10']);
        $this->berto->profile->update(['birthdate' => '2010-05-10']);
        $this->connectBoth();

        $this->travelTo('2027-01-10 12:00:00');

        $this->assertNotConnected();
        $this->as($this->ana)->getJson('/api/connections')->assertJsonPath('meta.total', 0);
    }

    public function test_conectar_sobre_una_conexion_sin_efecto_se_ve_igual_que_tras_una_ruptura(): void
    {
        $this->ana->profile->update(['birthdate' => '2009-01-10']);
        $this->berto->profile->update(['birthdate' => '2010-05-10']);
        $this->connectBoth();
        $this->travelTo('2027-01-10 12:00:00');

        foreach ([[$this->ana, $this->berto], [$this->berto, $this->ana]] as [$user, $other]) {
            $url = "/api/comparisons/{$other->issueComparisonCode()}";
            $this->as($user)->getJson($url)->assertJsonPath('data.comparison.connection_status', null);
            $this->connect($user, $other)->assertJsonPath('data.status', 'interested');
            $this->getJson($url)->assertJsonPath('data.comparison.connection_status', 'interested');
        }

        // Aunque lo hayan pulsado las dos, siguen siendo de grupos de edad distintos
        $this->assertNotConnected();
        $this->assertSame(1, $this->connectionNotices($this->ana)->count());
    }

    /**
     * @return array<string, array{callable(self): void}>
     */
    public static function breakups(): array
    {
        return [
            'la rompe' => [fn (self $test) => $test->as($test->ana)->deleteJson("/api/connections/{$test->berto->id}")->assertOk()],
            'lo desactiva' => [fn (self $test) => $test->as($test->ana)->putJson('/api/profile', ['soulmates_enabled' => false])->assertOk()],
        ];
    }

    #[DataProvider('breakups')]
    public function test_al_romper_no_queda_un_interes_de_cuando_la_conexion_no_tenia_efecto(callable $break): void
    {
        $this->connectBoth();
        $this->ana->forceFill(['is_banned' => true])->save();
        $this->connect($this->berto, $this->ana)->assertJsonPath('data.status', 'interested');
        $this->ana->forceFill(['is_banned' => false])->save();
        $this->connect($this->berto, $this->ana)->assertJsonPath('data.status', 'connected');

        $break($this);

        $this->assertDatabaseCount('connection_interests', 0);
    }

    public function test_una_suspension_deja_la_conexion_sin_efecto_mientras_dura(): void
    {
        $this->connectBoth();
        $this->berto->forceFill(['is_banned' => true, 'banned_until' => now()->addDays(7)])->save();
        $this->assertNotConnected();

        $this->travel(8)->days();
        $this->assertTrue(app(ConnectionService::class)->areConnected($this->ana->fresh(), $this->berto->fresh()));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function withdrawals(): array
    {
        return [
            'lo desactiva' => [['soulmates_enabled' => false]],
            'cambia de grupo de edad' => [['birthdate' => '2010-05-10']],
            'borra la fecha' => [['birthdate' => null]],
        ];
    }

    #[DataProvider('withdrawals')]
    public function test_desactivar_almas_gemelas_rompe_las_conexiones_y_retira_los_intereses(array $change): void
    {
        $this->connectBoth();
        $carla = $this->voter('carla');
        $this->connect($this->ana, $carla);

        $this->as($this->ana)->putJson('/api/profile', $change)->assertOk();

        $this->assertDatabaseCount('connections', 0);
        $this->assertDatabaseCount('connection_interests', 0);
        $this->assertDatabaseMissing('notifications', ['type' => ConnectedNotification::class]);
        $this->connect($this->ana, $this->berto, 403)->assertJsonPath('error.code', 'soulmates_disabled');
        $this->assertDatabaseCount('connection_interests', 0);
    }

    public function test_no_puede_conectar_consigo(): void
    {
        $this->connect($this->ana, $this->ana, 422);
    }

    public function test_hay_un_maximo_de_conectar_al_dia(): void
    {
        $this->assertSame(30, config('affinity.connections.per_day'));
        config(['affinity.connections.per_day' => 2]);

        // Los rechazados no cuentan
        $this->connect($this->ana, $this->ana, 422);
        $this->connect($this->ana, $this->berto);
        $this->connect($this->ana, $this->berto);
        $this->connect($this->ana, $this->voter('carla'), 429)->assertJsonPath('error.code', 'too_many_requests');
        $this->connect($this->berto, $this->ana);

        $this->travel(1)->days();
        $this->connect($this->ana, $this->berto);
    }

    public function test_el_aviso_de_alguien_con_el_perfil_privado_lleva_a_las_conexiones(): void
    {
        $this->berto->profile->update(['is_public' => false]);
        $this->connectBoth();

        $this->assertSame('/conexiones', $this->connectionNotices($this->ana)->sole()->data['url']);
        $this->as($this->ana)->getJson('/api/connections')->assertJsonPath('data.0.name', 'berto')->assertJsonPath('data.0.username', null);

        // Se le puede reportar igual
        $this->postJson('/api/reports', ['reportable_type' => 'user', 'reportable_id' => $this->berto->id, 'reason' => 'acoso'])->assertCreated();
    }

    public function test_desde_una_comparacion_se_puede_conectar_y_retirarse_con_el_codigo(): void
    {
        $url = "/api/comparisons/{$this->berto->issueComparisonCode()}";
        $status = 'data.comparison.connection_status';

        $this->connect($this->berto, $this->ana);
        $this->as($this->ana)->getJson($url)->assertJsonPath($status, null);

        $this->postJson("{$url}/connection")->assertOk()->assertJsonPath('data.status', 'connected');
        $this->getJson($url)->assertJsonPath($status, 'connected');

        $this->deleteJson("{$url}/connection")->assertOk();
        $this->assertNotConnected();
        $this->postJson("{$url}/connection")->assertOk()->assertJsonPath('data.status', 'interested');
        $this->getJson($url)->assertJsonPath($status, 'interested');

        // Con el enlace propio, y tras un bloqueo, como el resto de la comparación
        $this->as($this->berto)->postJson("{$url}/connection")->assertUnprocessable();
        $this->postJson("/api/profile/blocks/{$this->ana->id}")->assertOk();
        $this->as($this->ana)->postJson("{$url}/connection")->assertNotFound();
        $this->deleteJson("{$url}/connection")->assertNotFound();
    }

    public function test_la_exportacion_lleva_las_conexiones_y_lo_propio_y_se_borra_con_la_cuenta(): void
    {
        $this->connectBoth();
        $this->connect($this->ana, $this->voter('carla'));
        // Un nombre que no pueda salir en los datos aleatorios de Ana: su correo podría ser «diego.ruiz@…»
        $this->connect($this->voter('diego_interesado'), $this->ana);
        $elena = $this->voter('elena');
        $this->connect($this->ana, $elena);
        $this->connect($elena, $this->ana);
        $this->as($this->ana)->deleteJson("/api/connections/{$elena->id}")->assertOk();

        $export = $this->getJson('/api/profile/export')->assertOk()
            ->assertJsonPath('data.connections', [
                ['user_id' => $this->berto->id, 'username' => 'berto', 'connected_at' => now()->toIso8601String()],
            ])
            ->assertJsonPath('data.connection_interests.*.username', ['carla'])
            ->assertJsonPath('data.broken_connections.*.username', ['elena']);
        $this->assertStringNotContainsString('diego_interesado', $export->getContent());

        $this->deleteJson('/api/profile', ['password' => 'password'])->assertSuccessful();
        foreach (['connections', 'connection_interests', 'connection_breaks'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseMissing('notifications', ['type' => ConnectedNotification::class]);
    }

    /** Persona que ha valorado igual que las demás los cinco títulos de la prueba. */
    private function voter(string $username): User
    {
        $user = $this->person($username);
        foreach ($this->items as $item) {
            Vote::factory()->create(['user_id' => $user->id, 'item_id' => $item->id, 'rating' => 90]);
        }

        return $user;
    }

    private function connect(User $user, User $target, int $status = 200): TestResponse
    {
        return $this->as($user)->postJson("/api/connections/{$target->id}")->assertStatus($status);
    }

    /** Sin el de la insignia «Alma gemela», que llega con la primera conexión. */
    private function connectionNotices(User $user): MorphMany
    {
        return $user->notifications()->where('type', ConnectedNotification::class);
    }

    private function connectBoth(): void
    {
        $this->connect($this->ana, $this->berto);
        $this->connect($this->berto, $this->ana)->assertJsonPath('data.status', 'connected');
    }

    private function assertNotConnected(): void
    {
        $service = app(ConnectionService::class);
        $this->assertFalse($service->areConnected($this->ana->fresh(), $this->berto->fresh()));
        $this->assertFalse($service->areConnected($this->berto->fresh(), $this->ana->fresh()));
    }
}

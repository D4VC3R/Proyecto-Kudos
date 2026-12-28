<?php

namespace Tests\Feature\Account;

use App\Actions\Account\DeleteAccountAction;
use App\Jobs\NotifyWishlistReleasesJob;
use App\Jobs\PushNewMessageJob;
use App\Jobs\SendPushJob;
use App\Models\Message;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Minishlink\WebPush\VAPID;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Avisos push: dispositivos, qué se avisa a quién y el envío. Las claves se generan en cada test y ninguna petición sale.
 */
class PushNotificationsTest extends TestCase
{
    use CreatesConversations, CreatesItems, RefreshDatabase;

    private const URL = '/api/push/subscriptions';

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/dispositivo-1';

    private User $ana;

    private User $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $vapid = VAPID::createVapidKeys();
        config(['kudos.push.vapid' => ['public_key' => $vapid['publicKey'], 'private_key' => $vapid['privateKey']]]);
        $this->ana = $this->person('ana');
        $this->luis = $this->person('luis');
    }

    /** @return array{endpoint: string, keys: array{p256dh: string, auth: string}} */
    private function device(string $endpoint = self::ENDPOINT): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => VAPID::createVapidKeys()['publicKey'],
                'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            ],
        ];
    }

    private function subscribe(User $user, string $endpoint = self::ENDPOINT): PushSubscription
    {
        $this->as($user)->postJson(self::URL, $this->device($endpoint))->assertOk();

        return PushSubscription::query()->where('endpoint', $endpoint)->sole();
    }

    /** @return list<array{0: string, 1: string}> Dispositivo y texto de cada aviso encolado. */
    private function queuedPushes(): array
    {
        return Queue::pushed(SendPushJob::class)
            ->map(fn (SendPushJob $job) => [PushSubscription::query()->find($job->subscriptionId)->endpoint, $job->payload['message']])
            ->sort()->values()->all();
    }

    public function test_da_de_alta_el_dispositivo_y_activa_los_avisos_que_no_se_habian_elegido(): void
    {
        $this->as($this->ana)->getJson('/api/push')->assertOk()
            ->assertExactJson(['data' => ['public_key' => config('kudos.push.vapid.public_key')]]);
        $this->getJson('/api/profile')->assertJsonPath('data.push_connections', false)->assertJsonPath('data.push_messages', false);
        $this->putJson('/api/profile', ['push_releases' => false])->assertOk();

        $this->subscribe($this->ana);
        $device = $this->device();
        $this->postJson(self::URL, $device)->assertOk();

        $subscription = $this->ana->pushSubscriptions()->sole();
        $this->assertSame($device['keys'], ['p256dh' => $subscription->p256dh, 'auth' => $subscription->auth]);
        $this->getJson('/api/profile')
            ->assertJsonPath('data.push_connections', true)
            ->assertJsonPath('data.push_messages', true)
            ->assertJsonPath('data.push_releases', false)
            ->assertJsonPath('data.push_offer_dismissed', true);
    }

    public function test_un_dispositivo_pasa_a_la_ultima_cuenta_que_lo_da_de_alta(): void
    {
        $previous = $this->subscribe($this->ana);
        $current = $this->subscribe($this->luis);

        $this->assertSame($this->luis->id, $current->user_id);
        // Un aviso de Ana que aún esperase en la cola ya no encuentra a quién enviarse.
        $this->assertNotSame($previous->id, $current->id);
    }

    public function test_al_pasar_del_maximo_de_dispositivos_se_borra_el_mas_antiguo(): void
    {
        config(['kudos.push.max_devices' => 2]);

        foreach (['uno', 'dos', 'tres'] as $name) {
            $this->subscribe($this->ana, "https://web.push.apple.com/{$name}");
        }

        $this->assertSame(
            ['https://web.push.apple.com/dos', 'https://web.push.apple.com/tres'],
            $this->ana->pushSubscriptions()->orderBy('id')->pluck('endpoint')->all(),
        );
    }

    #[DataProvider('invalidDevices')]
    public function test_rechaza_direcciones_que_no_son_de_un_servicio_push_y_claves_mal_formadas(array $change, string $field, string $message): void
    {
        $this->as($this->ana)->postJson(self::URL, array_replace_recursive($this->device(), $change))
            ->assertStatus(422)
            ->assertJsonPath('error.details', [$field => [$message]]);
    }

    public static function invalidDevices(): iterable
    {
        foreach ([
            'http' => 'http://fcm.googleapis.com/a',
            'ip interna' => 'https://169.254.169.254/latest',
            'servicio interno' => 'https://kudos-app/api/health',
            'otra web' => 'https://ejemplo.com/a',
            'el host como subdominio' => 'https://fcm.googleapis.com.ejemplo.com/a',
            'el host como sufijo' => 'https://ejemplo-push.apple.com/a',
            'el host como usuario' => 'https://fcm.googleapis.com@ejemplo.com/a',
            'el host en la ruta' => 'https://ejemplo.com/web.push.apple.com/a',
            'barra invertida' => 'https://ejemplo.com\\.push.apple.com/a',
            'con puerto' => 'https://fcm.googleapis.com:8080/a',
            'demasiado larga' => 'https://fcm.googleapis.com/'.str_repeat('a', 1024),
        ] as $name => $endpoint) {
            yield $name => [['endpoint' => $endpoint], 'endpoint', 'El servicio de avisos de este navegador no es válido.'];
        }

        yield 'clave corta' => [['keys' => ['p256dh' => 'BA']], 'keys.p256dh', 'Las claves de este navegador no son válidas.'];
        yield 'secreto corto' => [['keys' => ['auth' => 'AA']], 'keys.auth', 'Las claves de este navegador no son válidas.'];
    }

    public function test_da_de_baja_solo_el_dispositivo_propio_y_repetirlo_no_falla(): void
    {
        $this->subscribe($this->ana);

        $this->as($this->luis)->deleteJson(self::URL, ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);

        $this->as($this->ana)->deleteJson(self::URL, ['endpoint' => self::ENDPOINT])->assertOk();
        $this->deleteJson(self::URL, ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_limita_las_altas_y_las_bajas_por_minuto(): void
    {
        config(['kudos.push.per_minute' => 1]);
        $this->subscribe($this->ana);

        $this->deleteJson(self::URL, ['endpoint' => self::ENDPOINT])->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests');
    }

    public function test_sin_claves_no_se_ofrecen_y_los_avisos_de_la_web_siguen_igual(): void
    {
        $this->subscribe($this->ana);
        config(['kudos.push.vapid.private_key' => null]);
        Queue::fake();

        $this->getJson('/api/push')->assertOk()->assertExactJson(['data' => ['public_key' => null]]);
        $this->postJson(self::URL, $this->device())->assertNotFound()->assertJsonPath('error.code', 'not_found');

        $this->connected($this->luis, $this->ana);
        $this->send($this->luis, $this->ana, 'Hola');
        $this->assertSame(1, $this->ana->notifications()->where('type', 'connected')->count());
        Queue::assertNotPushed(SendPushJob::class);
        Queue::assertNotPushed(PushNewMessageJob::class);
    }

    public function test_una_conexion_nueva_avisa_en_cada_dispositivo_de_quien_lo_tiene_activado(): void
    {
        $this->subscribe($this->ana);
        $this->subscribe($this->ana, 'https://web.push.apple.com/movil');
        $this->subscribe($this->luis, 'https://web.push.apple.com/luis');
        $this->putJson('/api/profile', ['push_connections' => false])->assertOk();
        Queue::fake([SendPushJob::class]);

        $this->connected($this->ana, $this->luis);

        $this->assertSame([
            [self::ENDPOINT, 'luis y tú habéis conectado.'],
            ['https://web.push.apple.com/movil', 'luis y tú habéis conectado.'],
        ], $this->queuedPushes());
        Queue::assertPushed(SendPushJob::class, fn (SendPushJob $job) => $job->payload === [
            'kind' => 'connected',
            'title' => 'Tienes una conexión nueva',
            'message' => 'luis y tú habéis conectado.',
            'url' => '/u/luis',
        ]);
    }

    public function test_un_estreno_avisa_a_quienes_lo_tienen_en_la_wishlist(): void
    {
        $item = $this->createItem($this->createCategory(), ['released_at' => '2026-12-18']);
        foreach ([$this->ana, $this->luis] as $user) {
            Vote::factory()->byUser($user)->forItem($item)->want()->create();
            $this->subscribe($user, "https://web.push.apple.com/{$user->username}");
        }
        Queue::fake([SendPushJob::class]);

        NotifyWishlistReleasesJob::dispatchSync([$item->id]);

        $message = "«{$item->name}», de tu wishlist, ya está disponible.";
        $this->assertSame(
            [['https://web.push.apple.com/ana', $message], ['https://web.push.apple.com/luis', $message]],
            $this->queuedPushes(),
        );
    }

    public function test_un_mensaje_avisa_de_quien_es_sin_su_texto_y_tras_unos_segundos(): void
    {
        $this->connected($this->ana, $this->luis);
        $this->subscribe($this->ana);
        Queue::fake();

        $clientId = (string) Str::uuid();
        $this->send($this->luis, $this->ana, 'Un secreto', clientId: $clientId);
        // El reintento de un envío que ya se guardó no vuelve a avisar.
        $this->send($this->luis, $this->ana, 'Un secreto', 200, $clientId);

        $job = Queue::pushed(PushNewMessageJob::class)->sole();
        $this->assertSame(config('kudos.push.message_delay_seconds'), $job->delay);
        $this->app->call([$job, 'handle']);

        $this->assertSame([
            'kind' => 'message',
            'title' => 'Mensaje nuevo',
            'message' => 'luis te ha escrito.',
            'url' => "/mensajes/{$this->luis->id}",
        ], Queue::pushed(SendPushJob::class)->sole()->payload);
        // No es un aviso de la web: allí ya están los mensajes no leídos.
        $this->assertSame(0, $this->ana->notifications()->where('type', 'message')->count());
    }

    public function test_varios_mensajes_seguidos_avisan_una_vez_hasta_que_se_leen_o_pasa_un_rato(): void
    {
        $this->connected($this->ana, $this->luis);
        $this->subscribe($this->ana);
        Queue::fake([SendPushJob::class]);

        $this->send($this->luis, $this->ana, 'Uno');
        $this->send($this->luis, $this->ana, 'Dos');
        Queue::assertPushedTimes(SendPushJob::class, 1);

        $this->as($this->ana)->postJson("/api/conversations/{$this->luis->id}/read", ['position' => 2])->assertSuccessful();
        $this->send($this->luis, $this->ana, 'Tres');
        Queue::assertPushedTimes(SendPushJob::class, 2);

        $this->travel(config('kudos.push.message_quiet_minutes') + 1)->minutes();
        $this->send($this->luis, $this->ana, 'Cuatro');
        Queue::assertPushedTimes(SendPushJob::class, 3);
    }

    #[DataProvider('silencedMessages')]
    public function test_no_avisa_de_un_mensaje(string $case): void
    {
        $this->connected($this->ana, $this->luis);
        $this->subscribe($this->ana);
        Queue::fake();
        $this->send($this->luis, $this->ana, 'Hola');

        match ($case) {
            'leído' => $this->as($this->ana)->postJson("/api/conversations/{$this->luis->id}/read", ['position' => 1])->assertSuccessful(),
            'desactivado' => $this->as($this->ana)->putJson('/api/profile', ['push_messages' => false])->assertOk(),
            'bloqueo' => $this->as($this->ana)->postJson("/api/profile/blocks/{$this->luis->id}")->assertSuccessful(),
            'borrado' => Message::query()->sole()->delete(),
            'cuenta borrada' => app(DeleteAccountAction::class)->execute($this->luis->fresh()),
        };
        $this->app->call([Queue::pushed(PushNewMessageJob::class)->sole(), 'handle']);

        Queue::assertNotPushed(SendPushJob::class);
    }

    public static function silencedMessages(): array
    {
        $cases = ['leído', 'desactivado', 'bloqueo', 'borrado', 'cuenta borrada'];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }

    public function test_el_envio_va_cifrado_y_firmado_con_la_direccion_del_sitio(): void
    {
        config(['app.frontend_url' => 'https://kudos.test']);
        Http::fake([self::ENDPOINT => Http::response(status: 201)]);

        SendPushJob::dispatchSync($this->subscribe($this->ana)->id, ['message' => 'luis te ha escrito.']);

        Http::assertSent(function (Request $request) {
            preg_match('/^vapid t=[^.]+\.([^.]+)\./', $request->header('Authorization')[0], $matches);
            $claims = json_decode(base64_decode(strtr($matches[1], '-_', '+/')), true);

            return $claims['sub'] === 'https://kudos.test'
                && $claims['aud'] === 'https://fcm.googleapis.com'
                && $request->hasHeader('Content-Encoding', 'aes128gcm')
                && $request->hasHeader('TTL', '86400')
                && $request->body() !== ''
                && ! str_contains($request->body(), 'luis');
        });
    }

    #[DataProvider('expiredStatuses')]
    public function test_borra_la_suscripcion_caducada(int $status): void
    {
        Http::fake([self::ENDPOINT => Http::response(status: $status)]);

        SendPushJob::dispatchSync($this->subscribe($this->ana)->id, ['message' => 'Hola']);

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public static function expiredStatuses(): array
    {
        return [[404], [410]];
    }

    public function test_un_fallo_temporal_se_reintenta_y_no_deja_ver_el_dispositivo(): void
    {
        $id = $this->subscribe($this->ana)->id;
        Http::fakeSequence(self::ENDPOINT)->pushStatus(503)->pushFailedConnection('Fallo en '.self::ENDPOINT);

        foreach (range(1, 2) as $attempt) {
            try {
                SendPushJob::dispatchSync($id, ['message' => 'Hola']);
                $sent = true;
            } catch (RuntimeException $e) {
                $sent = false;
                $this->assertStringNotContainsString(self::ENDPOINT, $e->getMessage());
            }
            $this->assertFalse($sent, 'Sin excepción, la cola no lo reintentaría.');
        }

        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_el_envio_no_sigue_redirecciones(): void
    {
        Http::fake([
            self::ENDPOINT => Http::response(status: 307, headers: ['Location' => 'http://169.254.169.254/latest']),
            '*' => Http::response(),
        ]);

        try {
            SendPushJob::dispatchSync($this->subscribe($this->ana)->id, ['message' => 'Hola']);
        } catch (RuntimeException) {
            // Una redirección cuenta como un envío fallido.
        }

        Http::assertSentCount(1);
    }

    public function test_un_aviso_en_cola_no_se_envia_si_mientras_hay_un_bloqueo(): void
    {
        $this->subscribe($this->ana);
        Queue::fake([SendPushJob::class]);
        $this->connected($this->ana, $this->luis);
        $this->send($this->luis, $this->ana, 'Hola');
        Http::fake();

        $this->as($this->ana)->postJson("/api/profile/blocks/{$this->luis->id}")->assertSuccessful();
        // El de la conexión y el del mensaje.
        $jobs = Queue::pushed(SendPushJob::class);
        $this->assertCount(2, $jobs);
        $jobs->each(fn (SendPushJob $job) => $this->app->call([$job, 'handle']));

        Http::assertNothingSent();
    }

    public function test_que_falle_el_envio_no_afecta_al_mensaje_ni_al_aviso_de_la_web(): void
    {
        $this->subscribe($this->ana);
        Http::fake([self::ENDPOINT => Http::response(status: 500)]);

        // En los tests la cola es síncrona: el envío falla dentro de la petición.
        $this->connected($this->ana, $this->luis);
        $this->send($this->luis, $this->ana, 'Hola');

        Http::assertSentCount(2);
        $this->assertSame(1, $this->ana->notifications()->where('type', 'connected')->count());
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_al_cerrar_sesion_se_da_de_baja_ese_dispositivo_o_todos(): void
    {
        $this->subscribe($this->ana);
        $this->subscribe($this->ana, 'https://web.push.apple.com/movil');
        $this->subscribe($this->luis, 'https://web.push.apple.com/luis');

        $this->as($this->ana)->postJson('/api/logout', ['push_endpoint' => 'https://web.push.apple.com/luis'])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 3);

        $this->as($this->ana)->postJson('/api/logout', ['push_endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(['https://web.push.apple.com/movil'], $this->ana->pushSubscriptions()->pluck('endpoint')->all());

        $this->as($this->ana)->postJson('/api/logout-all')->assertOk();
        $this->assertSame([$this->luis->id], PushSubscription::query()->pluck('user_id')->all());
    }

    public function test_la_exportacion_incluye_los_dispositivos_sin_sus_claves(): void
    {
        $subscription = $this->subscribe($this->ana);

        $this->getJson('/api/profile/export')->assertOk()
            ->assertJsonPath('data.profile.push_messages', true)
            ->assertJsonPath('data.push_subscriptions', [
                ['endpoint' => self::ENDPOINT, 'created_at' => $subscription->created_at->toIso8601String()],
            ]);
    }
}

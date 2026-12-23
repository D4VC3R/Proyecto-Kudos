<?php

namespace Tests\Feature\Social;

use App\Actions\Account\DeleteAccountAction;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Social\ConnectionService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesConversations;
use Tests\TestCase;

/**
 * La conversación que conserva quien se queda cuando la otra persona borra su cuenta.
 */
class DeletedAccountConversationTest extends TestCase
{
    use CreatesConversations, RefreshDatabase;

    // Se busca en las respuestas: que no pueda salir en los datos aleatorios de Ana, como «berto» en «Alberto».
    private const USERNAME = 'berto_borrado';

    private const DELETED = ['id' => null, 'name' => 'Cuenta borrada', 'username' => null, 'avatar' => null];

    private User $ana;

    private User $berto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 12:00:00');
        $this->ana = $this->person('ana');
        $this->berto = $this->person(self::USERNAME);
        $this->berto->profile->update(['avatar' => 'avatars/'.self::USERNAME.'.webp']);
        $this->connected($this->ana, $this->berto);
    }

    public function test_quien_se_queda_lee_la_conversacion_entera_sin_saber_de_quien_era(): void
    {
        $this->send($this->ana, $this->berto, 'Hola');
        $this->send($this->berto, $this->ana, 'Adiós');
        $id = Conversation::query()->sole()->id;
        $this->as($this->ana)->getJson("/api/conversations/{$this->berto->id}/messages?after=1")->assertJsonPath('meta.conversation_id', $id);

        $this->as($this->berto)->deleteJson('/api/profile', ['password' => 'password'])->assertSuccessful();

        $this->as($this->ana);
        $responses = [
            $this->getJson('/api/conversations')->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $id)
                ->assertJsonPath('data.0.partner', self::DELETED)
                ->assertJsonPath('data.0.last_message.body', 'Adiós')
                ->assertJsonPath('data.0.last_message.is_mine', false)
                ->assertJsonPath('data.0.unread_count', 1),
            $this->getJson("/api/conversations/{$id}/messages")->assertOk()
                ->assertJsonPath('data.*.body', ['Hola', 'Adiós'])
                ->assertJsonPath('data.*.is_mine', [true, false])
                ->assertJsonPath('meta', ['partner' => self::DELETED, 'conversation_id' => $id, 'has_more' => false]),
            $this->getJson('/api/profile/export')->assertOk()
                ->assertJsonPath('data.sent_messages.*.body', ['Hola'])
                ->assertJsonPath('data.sent_messages.0.recipient_id', null)
                ->assertJsonPath('data.sent_messages.0.recipient_username', null),
        ];
        foreach ($responses as $response) {
            $this->assertStringNotContainsString($this->berto->id, $response->getContent());
            $this->assertStringNotContainsString(self::USERNAME, $response->getContent());
        }

        $this->getJson('/api/conversations/unread-count')->assertJsonPath('data.unread_count', 1);
        $this->postJson("/api/conversations/{$id}/read", ['position' => 2])->assertOk();
        $this->getJson('/api/conversations/unread-count')->assertJsonPath('data.unread_count', 0);
    }

    public function test_no_se_puede_escribir_en_ella_y_solo_la_borra_quien_se_queda(): void
    {
        $messageId = $this->send($this->ana, $this->berto, 'Hola')->json('data.id');
        $id = Conversation::query()->sole()->id;

        // Mientras la otra cuenta existe, no se borra entera ni responde por su id
        $this->as($this->ana)->deleteJson("/api/conversations/{$id}")->assertNotFound();
        $this->getJson("/api/conversations/{$id}/messages")->assertNotFound();

        app(DeleteAccountAction::class)->execute($this->berto);

        foreach ([$id, $this->berto->id] as $partner) {
            $this->postJson("/api/conversations/{$partner}/messages", ['client_id' => (string) Str::uuid(), 'body' => 'Hola'])->assertNotFound();
            $this->getJson("/api/conversations/{$partner}/matches")->assertNotFound();
            $this->deleteJson("/api/conversations/{$partner}/messages/{$messageId}")->assertNotFound();
        }
        $this->getJson("/api/conversations/{$this->berto->id}/messages")->assertNotFound();

        $this->as($this->person('carla'));
        $this->getJson("/api/conversations/{$id}/messages")->assertNotFound();
        $this->postJson("/api/conversations/{$id}/read", ['position' => 1])->assertNotFound();
        $this->deleteJson("/api/conversations/{$id}")->assertNotFound();
        $this->assertDatabaseCount('messages', 1);

        $this->as($this->ana)->deleteJson("/api/conversations/{$id}")->assertOk();
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_si_las_dos_borran_su_cuenta_no_queda_nada(): void
    {
        $this->send($this->ana, $this->berto, 'Hola');
        $this->send($this->berto, $this->ana, 'Adiós');

        app(DeleteAccountAction::class)->execute($this->berto);
        $this->assertDatabaseCount('messages', 2);
        app(DeleteAccountAction::class)->execute($this->ana);

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
    }

    /**
     * @return array<string, array{Closure(self): mixed}>
     */
    public static function hidden(): array
    {
        return [
            'conexión rota' => [fn (self $test) => app(ConnectionService::class)->disconnect($test->berto, $test->ana)],
            'bloqueo' => [fn (self $test) => $test->as($test->ana)->postJson("/api/profile/blocks/{$test->berto->id}")->assertOk()],
            '«Almas gemelas» desactivado' => [fn (self $test) => $test->as($test->ana)->putJson('/api/profile', ['soulmates_enabled' => false])->assertOk()],
            'suspensión' => [fn (self $test) => $test->berto->forceFill(['is_banned' => true])->save()],
        ];
    }

    #[DataProvider('hidden')]
    public function test_una_conversacion_que_ya_no_se_veia_no_reaparece_y_se_borra_a_los_30_dias(Closure $hide): void
    {
        $this->send($this->berto, $this->ana, 'Hola');
        $id = Conversation::query()->sole()->id;
        $hide($this);

        app(DeleteAccountAction::class)->execute($this->berto);

        $this->as($this->ana)->getJson('/api/conversations')->assertJsonPath('meta.total', 0);
        $this->getJson("/api/conversations/{$id}/messages")->assertNotFound();
        $this->assertDatabaseCount('messages', 1);
        $this->travelTo('2027-01-21 12:00:00');
        $this->artisan('schedule:test', ['--name' => 'conversations:prune']);
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_desactivar_almas_gemelas_despues_no_se_la_quita(): void
    {
        $this->send($this->berto, $this->ana, 'Hola');
        app(DeleteAccountAction::class)->execute($this->berto);

        $this->as($this->ana)->putJson('/api/profile', ['soulmates_enabled' => false])->assertOk();

        $this->getJson('/api/conversations')->assertJsonPath('data.0.last_message.body', 'Hola');
        $this->assertNull(DB::table('conversations')->sole()->closed_at);
    }
}

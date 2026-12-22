<?php

namespace Tests\Feature\Chat;

use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Services\ConnectionService;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Reportes de mensajes privados: qué copia ve la administración, cuánto dura y qué recibe el autor.
 */
class MessageReportTest extends TestCase
{
    use CreatesConversations, InteractsWithUsers, RefreshDatabase;

    private User $ana;

    private User $berto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 12:00:00');
        $this->ana = $this->person('ana');
        $this->berto = $this->person('berto');
        $this->connected($this->ana, $this->berto);
    }

    public function test_la_administracion_ve_el_mensaje_reportado_con_los_cinco_de_antes_y_los_cinco_de_despues(): void
    {
        foreach (range(1, 14) as $n) {
            $this->send($n % 2 ? $this->ana : $this->berto, $n % 2 ? $this->berto : $this->ana, "Mensaje {$n}");
        }
        $reported = Message::query()->where('body', 'Mensaje 8')->sole();

        // Quien reporta no recibe la copia
        $this->assertStringNotContainsString('Mensaje', $this->report($this->ana, $reported)->getContent());
        $this->report($this->ana, $reported, 409);
        // Lo que pase después no la cambia
        Message::query()->where('body', 'Mensaje 7')->delete();

        $this->actingAsAdmin();
        $this->getJson('/api/admin/reports?reportable_type=message')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reportable_type', 'message')
            ->assertJsonPath('data.0.reporter.name', 'ana')
            ->assertJsonPath('data.0.content.author', ['id' => $this->berto->id, 'name' => 'berto'])
            ->assertJsonPath('data.0.content.excerpt', 'Mensaje 8')
            ->assertJsonPath('data.0.content.is_deleted', false)
            ->assertJsonPath('data.0.content.messages.*.body', array_map(fn (int $n) => "Mensaje {$n}", range(3, 13)))
            ->assertJsonPath('data.0.content.messages.4', ['body' => 'Mensaje 7', 'sent_at' => now()->toIso8601String(), 'sent_by' => 'reporter', 'is_reported' => false])
            ->assertJsonPath('data.0.content.messages.5', ['body' => 'Mensaje 8', 'sent_at' => now()->toIso8601String(), 'sent_by' => 'author', 'is_reported' => true]);
    }

    public function test_solo_se_reportan_los_mensajes_recibidos_tambien_despues_de_romper(): void
    {
        $this->send($this->berto, $this->ana, 'Insulto');
        $message = Message::query()->sole();

        $this->report($this->berto, $message, 422);
        $this->report($this->person('carla'), $message, 422)
            ->assertJsonPath('error.details.reportable_id.0', 'El contenido que intentas reportar no existe.');

        app(ConnectionService::class)->disconnect($this->berto, $this->ana);
        $this->report($this->ana, $message);
    }

    public function test_al_eliminar_el_mensaje_su_autor_recibe_el_motivo_sin_el_texto(): void
    {
        $this->send($this->berto, $this->ana, 'Insulto');
        $message = Message::query()->sole();
        $id = $this->report($this->ana, $message)->json('data.id');
        $log = Log::spy();
        $log->shouldReceive('channel')->andReturnSelf();

        $this->actingAsAdmin();
        $this->postJson("/api/admin/reports/{$id}/resolve", ['action' => 'hide', 'note' => 'Falta el respeto'])->assertUnprocessable();
        $this->postJson("/api/admin/reports/{$id}/resolve", ['action' => 'delete', 'note' => 'Falta el respeto'])->assertOk()
            ->assertJsonPath('meta.content_action', 'deleted')
            ->assertJsonPath('data.content.excerpt', 'Insulto')
            ->assertJsonPath('data.content.is_deleted', true);

        $this->assertModelMissing($message);
        $notice = $this->berto->notifications()->where('data', 'like', '%content_removed%')->sole()->data;
        $this->assertStringStartsWith('Tu mensaje privado del 22/12/2026 se ha eliminado. Motivo: Acoso. Falta el respeto.', $notice['message']);
        $this->assertStringNotContainsString('Insulto', json_encode($notice));
        $this->assertStringNotContainsString('ana', json_encode($notice));
        $log->shouldHaveReceived('info')->once()
            ->withArgs(fn (string $event, array $context) => $event === 'admin.report.resolve' && ! str_contains(json_encode($context), 'Insulto'));
    }

    public function test_la_copia_sobrevive_al_borrado_de_la_cuenta_y_se_borra_a_los_12_meses(): void
    {
        $this->send($this->berto, $this->ana, 'Insulto');
        $id = $this->report($this->ana, Message::query()->sole())->json('data.id');

        $this->as($this->berto)->deleteJson('/api/profile', ['password' => 'password'])->assertSuccessful();
        $this->assertDatabaseCount('messages', 0);
        $admin = $this->actingAsAdmin();
        $this->getJson('/api/admin/reports')->assertJsonPath('data.0.content.excerpt', 'Insulto')
            ->assertJsonPath('data.0.content.author', null)
            ->assertJsonPath('data.0.content.is_deleted', true);

        $this->travelTo('2027-12-22 11:59:00');
        $this->artisan('schedule:test', ['--name' => 'reported-messages:prune']);
        $this->assertNotNull(Report::query()->sole()->message_copy);
        $this->travelTo('2027-12-22 12:00:00');
        $this->artisan('schedule:test', ['--name' => 'reported-messages:prune']);
        $this->assertNull(Report::query()->sole()->message_copy);

        $this->as($admin)->getJson('/api/admin/reports')->assertJsonPath('data.0.content', null);
        $this->postJson("/api/admin/reports/{$id}/resolve", ['action' => 'dismiss'])->assertOk();
    }

    public function test_reportar_un_mensaje_que_se_borra_a_la_vez_da_el_error_de_siempre(): void
    {
        $this->send($this->berto, $this->ana, 'Insulto');
        $message = Message::query()->sole();

        // Berto borra su cuenta justo antes de que el reporte bloquee las dos filas.
        $deleted = false;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection) use (&$deleted) {
            if (! $deleted && str_contains($sql, 'from "users"') && str_ends_with($sql, 'for update')) {
                $deleted = true;
                $this->berto->delete();
            }
        });

        $this->report($this->ana, $message, 422);

        $this->assertTrue($deleted);
        $this->assertDatabaseCount('reports', 0);
    }

    private function report(User $reporter, Message $message, int $status = 201): TestResponse
    {
        return $this->as($reporter)->postJson('/api/reports', [
            'reportable_type' => 'message',
            'reportable_id' => $message->id,
            'reason' => 'acoso',
        ])->assertStatus($status);
    }
}

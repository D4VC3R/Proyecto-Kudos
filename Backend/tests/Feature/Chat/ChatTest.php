<?php

namespace Tests\Feature\Chat;

use App\Models\Category;
use App\Models\Item;
use App\Models\Message;
use App\Models\User;
use App\Models\Vote;
use App\Services\ConnectionService;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Chat entre conexiones: quién lee y escribe, qué pasa al dejar de estar conectadas y qué se guarda.
 */
class ChatTest extends TestCase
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

    public function test_dos_personas_conectadas_se_escriben_y_se_leen(): void
    {
        // Sin mensajes: se puede abrir, pero no sale en la lista
        $this->as($this->ana)->getJson($this->url($this->berto))->assertOk()->assertExactJson([
            'data' => [],
            'meta' => [
                'partner' => ['id' => $this->berto->id, 'name' => 'berto', 'username' => 'berto', 'avatar' => null],
                'has_more' => false,
            ],
        ]);
        $this->getJson('/api/conversations')->assertOk()->assertJsonPath('meta.total', 0);

        $clientId = (string) Str::uuid();
        $id = $this->send($this->ana, $this->berto, "Hola\n¿Qué tal? 🎬", clientId: $clientId)
            ->assertJsonPath('data.client_id', $clientId)
            ->assertJsonPath('data.is_mine', true)
            ->json('data.id');
        $this->send($this->berto, $this->ana, 'Bien');

        $this->as($this->berto)->getJson($this->url($this->ana))->assertOk()
            ->assertJsonPath('data.0', [
                'id' => $id,
                'position' => 1,
                'is_mine' => false,
                'body' => "Hola\n¿Qué tal? 🎬",
                'created_at' => now()->toIso8601String(),
            ])
            ->assertJsonPath('data.*.position', [1, 2]);

        $this->as($this->ana)->getJson('/api/conversations')->assertOk()->assertExactJson([
            'data' => [[
                'partner' => ['id' => $this->berto->id, 'name' => 'berto', 'username' => 'berto', 'avatar' => null],
                'last_message' => ['body' => 'Bien', 'is_mine' => false, 'created_at' => now()->toIso8601String()],
                'unread_count' => 1,
            ]],
            'meta' => ['current_page' => 1, 'per_page' => 20, 'total' => 1, 'last_page' => 1],
        ]);
    }

    public function test_los_mensajes_se_piden_por_paginas_o_solo_los_nuevos(): void
    {
        config(['kudos.chat.messages_per_page' => 2]);
        foreach (range(1, 5) as $n) {
            $this->send($n % 2 ? $this->ana : $this->berto, $n % 2 ? $this->berto : $this->ana, "Mensaje {$n}");
        }
        $url = $this->url($this->berto);
        $this->as($this->ana);

        foreach ([
            '' => [[4, 5], true],
            '?before=4' => [[2, 3], true],
            '?before=2' => [[1], false],
            '?after=0' => [[1, 2], true],
            '?after=3' => [[4, 5], false],
            '?after=5' => [[], false],
        ] as $query => [$positions, $hasMore]) {
            $this->getJson($url.$query)->assertOk()
                ->assertJsonPath('data.*.position', $positions)
                ->assertJsonPath('meta.has_more', $hasMore);
        }

        foreach (['?after=1&before=3', '?after=x', '?before=-1', '?after=99999999999'] as $query) {
            $this->getJson($url.$query)->assertUnprocessable();
        }
    }

    public function test_la_posicion_de_un_mensaje_borrado_no_se_reutiliza(): void
    {
        $this->send($this->ana, $this->berto, 'Uno');
        $id = $this->send($this->ana, $this->berto, 'Dos')->json('data.id');

        // Solo lo borra quien lo escribió
        $this->as($this->berto)->deleteJson("{$this->url($this->ana)}/{$id}")->assertNotFound();
        $this->as($this->ana)->deleteJson("{$this->url($this->berto)}/{$id}")->assertOk();
        $this->assertDatabaseMissing('messages', ['id' => $id]);

        $this->send($this->ana, $this->berto, 'Tres');
        $this->as($this->berto)->getJson("{$this->url($this->ana)}?after=2")->assertJsonPath('data.*.body', ['Tres']);
    }

    public function test_los_no_leidos_bajan_al_leer_y_nunca_vuelven_atras(): void
    {
        $carla = $this->person('carla');
        $this->connected($this->ana, $carla);
        foreach (['Uno', 'Dos', 'Tres'] as $body) {
            $this->send($this->berto, $this->ana, $body);
        }
        $this->send($this->ana, $this->berto, 'Respuesta');
        $this->travel(1)->minutes();
        $this->send($carla, $this->ana, 'Hola');

        $this->as($this->ana)->getJson('/api/conversations')
            ->assertJsonPath('data.*.partner.name', ['carla', 'berto'])
            ->assertJsonPath('data.*.unread_count', [1, 3]);
        $this->getJson('/api/conversations/unread-count')->assertOk()->assertExactJson(['data' => ['unread_count' => 4]]);

        // Más allá del último no adelanta los que lleguen después
        foreach ([[2, 2], [1, 2], [999, 1]] as [$position, $unread]) {
            $this->postJson("/api/conversations/{$this->berto->id}/read", ['position' => $position])->assertOk();
            $this->getJson('/api/conversations/unread-count')->assertJsonPath('data.unread_count', $unread);
        }
        $this->send($this->berto, $this->ana, 'Cuatro');
        $this->as($this->ana)->getJson('/api/conversations/unread-count')->assertJsonPath('data.unread_count', 2);
        $this->as($this->berto)->getJson('/api/conversations/unread-count')->assertJsonPath('data.unread_count', 1);
    }

    public function test_repetir_un_envio_no_lo_duplica(): void
    {
        $clientId = (string) Str::uuid();
        $id = $this->send($this->ana, $this->berto, 'Hola', clientId: $clientId)->json('data.id');

        $this->send($this->ana, $this->berto, 'Hola', 200, $clientId)->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('messages', 1);

        // El identificador es de quien lo genera
        $this->send($this->berto, $this->ana, 'Hola', 201, $clientId);
    }

    public function test_el_texto_tiene_un_maximo_y_no_puede_ir_vacio_ni_romper_el_guardado(): void
    {
        $this->send($this->ana, $this->berto, str_repeat('ñ', 1000));

        foreach (['', '   ', str_repeat('ñ', 1001), "nulo\0dentro"] as $body) {
            $this->send($this->ana, $this->berto, $body, 422)->assertJsonPath('error.code', 'validation_error');
        }
        $this->send($this->ana, $this->berto, 'Hola', 422, 'no-es-un-uuid');
        $this->post($this->url($this->berto), ['client_id' => (string) Str::uuid(), 'body' => "mal\xC3\x28"], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }

    public function test_hay_un_maximo_de_envios_por_minuto_y_por_dia(): void
    {
        $this->assertSame([20, 500], [config('kudos.chat.per_minute'), config('kudos.chat.per_day')]);
        config(['kudos.chat.per_minute' => 2, 'kudos.chat.per_day' => 3]);

        $this->send($this->ana, $this->berto, 'Uno');
        $this->send($this->ana, $this->berto, 'Dos');
        $this->send($this->ana, $this->berto, 'Tres', 429)->assertJsonPath('error.code', 'too_many_requests');
        $this->send($this->berto, $this->ana, 'El límite es de cada persona');

        $this->travel(61)->seconds();
        $this->send($this->ana, $this->berto, 'Tres');
        $this->travel(61)->seconds();
        $this->send($this->ana, $this->berto, 'Cuatro', 429);
        $this->travel(1)->days();
        $this->send($this->ana, $this->berto, 'Cuatro');
    }

    public function test_para_empezar_a_hablar_salen_los_titulos_en_los_que_coinciden_sin_notas_ni_desacuerdos(): void
    {
        $this->as($this->ana)->getJson("/api/conversations/{$this->berto->id}/matches")->assertOk()->assertExactJson(['data' => []]);

        $category = Category::factory()->create();
        $titles = collect(['Dune' => [90, 85], 'Arrival' => [80, 80], 'Cats' => [100, 10], 'Alien' => [79, 95]])
            ->map(function (array $ratings, string $name) use ($category) {
                $item = Item::factory()->create(['name' => $name, 'category_id' => $category->id]);
                foreach ([$this->ana, $this->berto] as $i => $user) {
                    Vote::factory()->byUser($user)->forItem($item)->create(['rating' => $ratings[$i]]);
                }

                return $item->id;
            });

        $this->getJson("/api/conversations/{$this->berto->id}/matches")->assertOk()->assertExactJson(['data' => [
            ['id' => $titles['Arrival'], 'name' => 'Arrival'],
            ['id' => $titles['Dune'], 'name' => 'Dune'],
        ]]);
    }

    public function test_nadie_mas_entra_en_la_conversacion_tampoco_la_administracion(): void
    {
        $id = $this->send($this->ana, $this->berto, 'Hola')->json('data.id');

        foreach ([$this->person('carla'), $this->actingAsAdmin()] as $other) {
            $this->assertClosedFor($other, $this->ana, $id);
            $this->as($other)->getJson('/api/conversations')->assertJsonPath('meta.total', 0);
        }
        $this->assertClosedFor($this->ana, $this->ana, $id);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/conversations')->assertUnauthorized();
        $this->getJson($this->url($this->ana))->assertUnauthorized();
    }

    /**
     * @return array<string, array{Closure(self): mixed, bool, 2?: bool}> lo que hace Berto, si cierra la conversación
     *                                                                    y si la borra.
     */
    public static function endings(): array
    {
        return [
            'rompe la conexión' => [fn (self $test) => $test->as($test->berto)->deleteJson("/api/connections/{$test->ana->id}")->assertOk(), true],
            'bloquea' => [fn (self $test) => $test->as($test->berto)->postJson("/api/profile/blocks/{$test->ana->id}")->assertOk(), true],
            'desactiva «Almas gemelas»' => [fn (self $test) => $test->as($test->berto)->putJson('/api/profile', ['soulmates_enabled' => false])->assertOk(), true],
            'cambia de grupo de edad' => [fn (self $test) => $test->as($test->berto)->putJson('/api/profile', ['birthdate' => '2010-05-10'])->assertOk(), true],
            'es suspendido' => [fn (self $test) => $test->berto->forceFill(['is_banned' => true])->save(), false],
            'borra su cuenta' => [fn (self $test) => $test->as($test->berto)->deleteJson('/api/profile', ['password' => 'password'])->assertSuccessful(), false, true],
        ];
    }

    #[DataProvider('endings')]
    public function test_sin_conexion_la_conversacion_deja_de_verse_y_no_se_sabe_por_que(Closure $end, bool $closes, bool $deletes = false): void
    {
        $id = $this->send($this->ana, $this->berto, 'Hola')->json('data.id');
        $this->send($this->berto, $this->ana, 'Adiós');

        $end($this);

        $this->assertClosedFor($this->ana, $this->berto, $id);
        $this->getJson('/api/conversations')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/conversations/unread-count')->assertJsonPath('data.unread_count', 0);
        if (! $deletes) {
            $this->assertDatabaseCount('messages', 2);
            $this->assertSame($closes, DB::table('conversations')->sole()->closed_at !== null);
        } else {
            $this->assertDatabaseCount('conversations', 0);
            $this->assertDatabaseCount('messages', 0);
        }
    }

    public function test_si_la_suspension_acaba_la_conversacion_vuelve(): void
    {
        $this->send($this->ana, $this->berto, 'Hola');
        $this->berto->forceFill(['is_banned' => true, 'banned_until' => now()->addDays(7)])->save();
        $this->as($this->ana)->getJson($this->url($this->berto))->assertNotFound();

        $this->travel(8)->days();
        $this->getJson($this->url($this->berto))->assertOk()->assertJsonPath('data.0.body', 'Hola');
    }

    public function test_al_volver_a_conectar_empieza_otra_conversacion_y_la_cerrada_se_borra_a_los_30_dias(): void
    {
        $this->send($this->ana, $this->berto, 'Antes');
        app(ConnectionService::class)->disconnect($this->berto, $this->ana);
        $this->connected($this->ana, $this->berto);

        $this->as($this->ana)->getJson($this->url($this->berto))->assertOk()->assertJsonPath('data', []);
        $this->send($this->ana, $this->berto, 'Después')->assertJsonPath('data.position', 1);

        $this->travelTo('2027-01-21 11:59:00');
        $this->artisan('schedule:test', ['--name' => 'conversations:prune']);
        $this->assertDatabaseCount('messages', 2);
        $this->travelTo('2027-01-21 12:00:00');
        $this->artisan('schedule:test', ['--name' => 'conversations:prune']);
        $this->assertSame(['Después'], Message::query()->pluck('body')->all());
        $this->assertDatabaseCount('conversations', 1);
    }

    /**
     * @return array<string, array{Closure(self): mixed}>
     */
    public static function races(): array
    {
        return [
            'rompe' => [fn (self $test) => app(ConnectionService::class)->disconnect($test->berto, $test->ana)],
            'borra la cuenta' => [fn (self $test) => $test->berto->delete()],
        ];
    }

    #[DataProvider('races')]
    public function test_un_envio_que_espera_mientras_la_conexion_acaba_no_se_cuela(Closure $end): void
    {
        // Berto termina justo antes de que el envío de Ana bloquee las dos filas.
        $ended = false;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings, Connection $connection) use (&$ended, $end) {
            if (! $ended && str_contains($sql, 'from "users"') && str_ends_with($sql, 'for update')) {
                $ended = true;
                $end($this);
            }
        });

        $this->send($this->ana, $this->berto, 'Hola', 404)->assertJsonPath('error.message', 'La conversación no existe.');

        $this->assertTrue($ended);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_pedir_los_mensajes_nuevos_cuesta_tres_consultas_y_la_lista_no_crece_con_las_conversaciones(): void
    {
        $this->send($this->berto, $this->ana, 'Hola');

        foreach (["{$this->url($this->berto)}?after=0", "{$this->url($this->berto)}?after=1"] as $url) {
            $this->assertLessThanOrEqual(3, $this->countQueries($url));
        }

        $one = $this->countQueries('/api/conversations');
        foreach (['carla', 'diego', 'elena'] as $name) {
            $other = $this->person($name);
            $this->connected($this->ana, $other);
            $this->send($other, $this->ana, 'Hola');
        }
        $this->assertSame($one, $this->countQueries('/api/conversations'));
    }

    public function test_el_texto_no_acaba_en_los_logs_ni_en_la_respuesta_si_falla_el_guardado(): void
    {
        $logged = '';
        Log::listen(function ($log) use (&$logged) {
            $logged .= $log->message.json_encode($log->context, JSON_PARTIAL_OUTPUT_ON_ERROR).($log->context['exception'] ?? '');
        });
        DB::statement('ALTER TABLE messages DROP COLUMN created_at');

        // Sin send(): la traza lleva los argumentos de las funciones del test.
        $response = $this->as($this->ana)
            ->postJson($this->url($this->berto), ['client_id' => (string) Str::uuid(), 'body' => 'Secreto'])
            ->assertServerError();

        $this->assertStringContainsString('insert into "messages"', $logged);
        $this->assertStringNotContainsString('Secreto', $logged.$response->getContent());
    }

    public function test_la_exportacion_lleva_los_mensajes_enviados_y_no_los_recibidos(): void
    {
        $this->send($this->ana, $this->berto, 'Enviado');
        $this->send($this->berto, $this->ana, 'Recibido');
        app(ConnectionService::class)->disconnect($this->berto, $this->ana);

        $export = $this->as($this->ana)->getJson('/api/profile/export')->assertOk()->assertJsonPath('data.sent_messages', [[
            'recipient_id' => $this->berto->id,
            'recipient_username' => 'berto',
            'body' => 'Enviado',
            'created_at' => now()->toIso8601String(),
        ]]);
        $this->assertStringNotContainsString('Recibido', $export->getContent());
    }

    private function url(User $partner): string
    {
        return "/api/conversations/{$partner->id}/messages";
    }

    private function countQueries(string $url): int
    {
        $this->as($this->ana);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function assertClosedFor(User $user, User $partner, string $messageId): void
    {
        $this->as($user);
        foreach ([
            $this->getJson($this->url($partner)),
            $this->getJson("{$this->url($partner)}?after=0"),
            $this->getJson("/api/conversations/{$partner->id}/matches"),
            $this->postJson($this->url($partner), ['client_id' => (string) Str::uuid(), 'body' => 'Hola']),
            $this->postJson("/api/conversations/{$partner->id}/read", ['position' => 1]),
            $this->deleteJson("{$this->url($partner)}/{$messageId}"),
        ] as $response) {
            $response->assertNotFound()
                ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'La conversación no existe.']]);
        }
    }
}

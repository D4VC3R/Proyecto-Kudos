<?php

namespace Tests\Feature\Health;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Tests\TestCase;

/**
 * Salud completa de la API: GET /api/health (base de datos, Redis y cola).
 */
class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // En el CI no hay Redis: se simula su respuesta. La cola de producción es la de base de datos.
        Redis::shouldReceive('connection->ping')->andReturn(true)->byDefault();
        config(['queue.default' => 'database']);
    }

    public function test_responde_200_si_la_base_de_datos_redis_y_la_cola_responden(): void
    {
        $this->pushJob('default', minutesAgo: 5);
        $this->pushJob('catalog', minutesAgo: 120);

        $this->get('/api/health')
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'ok']])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_responde_503_sin_detalles_si_la_base_de_datos_no_responde(): void
    {
        Log::spy();
        // La cola sync no consulta la base de datos: así solo falla la comprobación de la base de datos.
        config([
            'queue.default' => 'sync',
            'database.connections.broken' => array_merge(config('database.connections.pgsql'), [
                'host' => '127.0.0.1',
                'port' => 1,
            ]),
            'database.default' => 'broken',
        ]);

        $response = $this->get('/api/health');

        // Antes de las aserciones: RefreshDatabase deshace la transacción en la conexión por defecto.
        config(['database.default' => 'pgsql']);

        $this->assertUnavailable($response);
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => array_keys($context['failures']) === ['database'])
            ->once();
    }

    public function test_responde_503_sin_detalles_si_redis_no_responde(): void
    {
        Log::spy();
        Redis::shouldReceive('connection->ping')->andThrow(new RuntimeException('Connection refused'));

        $this->assertUnavailable($this->get('/api/health'));
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => array_keys($context['failures']) === ['redis'])
            ->once();
    }

    public function test_responde_503_si_el_worker_no_atiende_la_cola_default(): void
    {
        Log::spy();
        $this->pushJob('default', minutesAgo: 16);

        $this->assertUnavailable($this->get('/api/health'));
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context) => array_keys($context['failures']) === ['queue'])
            ->once();
    }

    public function test_responde_503_si_la_cola_catalog_supera_su_margen(): void
    {
        $this->pushJob('catalog', minutesAgo: 721);

        $this->assertUnavailable($this->get('/api/health'));
    }

    public function test_los_jobs_retrasados_o_reservados_no_cuentan_como_atasco(): void
    {
        // Retrasado: aún no está listo, aunque se encolara hace mucho.
        $this->pushJob('default', minutesAgo: -10);
        // Reservado: el worker ya lo está procesando.
        $this->pushJob('default', minutesAgo: 60, reserved: true);

        $this->get('/api/health')->assertOk();
    }

    private function pushJob(string $queue, int $minutesAgo, bool $reserved = false): void
    {
        DB::table('jobs')->insert([
            'queue' => $queue,
            'payload' => '{}',
            'attempts' => $reserved ? 1 : 0,
            'reserved_at' => $reserved ? now()->getTimestamp() : null,
            'available_at' => now()->subMinutes($minutesAgo)->getTimestamp(),
            'created_at' => now()->subMinutes(max($minutesAgo, 0))->getTimestamp(),
        ]);
    }

    private function assertUnavailable($response): void
    {
        $response->assertStatus(503)
            ->assertExactJson([
                'error' => [
                    'code' => 'service_unavailable',
                    'message' => 'El servicio no está disponible en este momento.',
                ],
            ])
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}

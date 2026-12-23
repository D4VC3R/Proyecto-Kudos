<?php

namespace App\Services\Site;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Throwable;

/**
 * Comprueba las dependencias de la API para GET /api/health: la base de datos, Redis y la cola.
 *
 * Va aparte de /up a propósito: /up lo usan deploy.sh y el healthcheck de nginx, y una cola atrasada
 * tras migrar no debe hacer fallar un despliegue ni reiniciar nginx.
 */
class HealthCheckService
{
    /**
     * Comprobaciones que fallan, con el motivo de cada una. Vacío si todo responde.
     *
     * @return array<string, string>
     */
    public function failures(): array
    {
        $checks = [
            'database' => fn () => $this->checkDatabase(),
            'redis' => fn () => $this->checkRedis(),
            'queue' => fn () => $this->checkQueue(),
        ];

        $failures = [];

        foreach ($checks as $name => $check) {
            try {
                $check();
            } catch (Throwable $e) {
                $failures[$name] = $e->getMessage();
            }
        }

        return $failures;
    }

    private function checkDatabase(): void
    {
        DB::connection()->select('select 1');
    }

    private function checkRedis(): void
    {
        // phpredis devuelve true y predis un estado "PONG"; solo false indica que no ha contestado.
        if (Redis::connection()->ping() === false) {
            throw new RuntimeException('Redis no responde al PING.');
        }
    }

    /**
     * La cola falla si el job listo más viejo (ni reservado ni retrasado) lleva esperando más de lo que
     * admite config/kudos.php: el worker está parado o atascado. Con la cola sync no hay nada que esperar.
     */
    private function checkQueue(): void
    {
        $connection = Queue::connection();
        $now = now()->getTimestamp();

        foreach (config('kudos.health.queue_max_age_minutes', []) as $queue => $maxMinutes) {
            $oldest = $connection->creationTimeOfOldestPendingJob($queue);

            if ($oldest !== null && $now - (int) $oldest > (int) $maxMinutes * 60) {
                throw new RuntimeException("El job más viejo de la cola {$queue} lleva ".intdiv($now - (int) $oldest, 60).' min esperando.');
            }
        }
    }
}

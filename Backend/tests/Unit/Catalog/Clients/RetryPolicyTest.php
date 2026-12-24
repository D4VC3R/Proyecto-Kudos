<?php

namespace Tests\Unit\Catalog\Clients;

use App\Catalog\Clients\RetryPolicy;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Tests\TestCase;

class RetryPolicyTest extends TestCase
{
    /** @param  array<string, string>  $headers */
    private function exception(int $status, array $headers = []): RequestException
    {
        return new RequestException(new Response(new PsrResponse($status, $headers)));
    }

    public function test_reintenta_ante_429_errores_del_servidor_y_fallos_de_conexion(): void
    {
        $this->assertTrue(RetryPolicy::shouldRetry($this->exception(429)));
        $this->assertTrue(RetryPolicy::shouldRetry($this->exception(500)));
        $this->assertTrue(RetryPolicy::shouldRetry($this->exception(503)));
        $this->assertTrue(RetryPolicy::shouldRetry(new ConnectionException('timeout')));
    }

    public function test_no_reintenta_ante_404_ni_otros_errores_del_cliente(): void
    {
        $this->assertFalse(RetryPolicy::shouldRetry($this->exception(404)));
        $this->assertFalse(RetryPolicy::shouldRetry($this->exception(400)));
        $this->assertFalse(RetryPolicy::shouldRetry($this->exception(401)));
        $this->assertFalse(RetryPolicy::shouldRetry(null));
    }

    public function test_la_espera_crece_con_cada_intento(): void
    {
        config(['catalog.http.retry_sleep_ms' => 500]);

        $this->assertSame(500, RetryPolicy::backoffMilliseconds(1));
        $this->assertSame(1000, RetryPolicy::backoffMilliseconds(2));
    }

    public function test_respeta_retry_after_con_tope(): void
    {
        config(['catalog.http.retry_sleep_ms' => 500, 'catalog.http.retry_after_max_seconds' => 10]);

        $this->assertSame(3000, RetryPolicy::backoffMilliseconds(1, $this->exception(429, ['Retry-After' => '3'])));
        $this->assertSame(10000, RetryPolicy::backoffMilliseconds(1, $this->exception(429, ['Retry-After' => '600'])));
        $this->assertSame(5000, RetryPolicy::backoffMilliseconds(1, $this->exception(503, ['Retry-After' => '5'])));
    }

    public function test_ignora_retry_after_no_numerico_o_sin_429(): void
    {
        config(['catalog.http.retry_sleep_ms' => 500]);

        $this->assertSame(1000, RetryPolicy::backoffMilliseconds(2, $this->exception(429, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT'])));
        $this->assertSame(1000, RetryPolicy::backoffMilliseconds(2, $this->exception(500, ['Retry-After' => '3'])));
        $this->assertSame(1000, RetryPolicy::backoffMilliseconds(2, new ConnectionException('timeout')));
    }
}

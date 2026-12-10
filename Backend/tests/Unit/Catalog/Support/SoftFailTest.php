<?php

namespace Tests\Unit\Catalog\Support;

use App\Catalog\Support\SoftFail;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class SoftFailTest extends TestCase
{
    public function test_or_null_devuelve_null_y_avisa_ante_un_fallo(): void
    {
        Log::spy();

        $result = SoftFail::orNull(
            fn () => throw new RuntimeException('la fuente falla'),
            'Aviso de prueba.',
            ['qid' => 'Q1'],
        );

        $this->assertNull($result);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Aviso de prueba.', ['qid' => 'Q1', 'error' => 'la fuente falla']);
    }

    public function test_or_null_vuelve_a_lanzar_stray_request_exception(): void
    {
        $this->expectException(StrayRequestException::class);

        SoftFail::orNull(fn () => throw new StrayRequestException('https://example.test'));
    }

    public function test_attempt_no_captura_invalid_argument_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SoftFail::attempt(fn () => throw new InvalidArgumentException('argumento'), fn () => 'no debe llamarse');
    }

    public function test_attempt_devuelve_lo_que_da_on_failure(): void
    {
        $result = SoftFail::attempt(
            fn () => throw new HttpClientException('fallo http'),
            fn (HttpClientException $e) => 'respaldo: '.$e->getMessage(),
        );

        $this->assertSame('respaldo: fallo http', $result);
    }

    public function test_remember_nullable_cachea_tambien_null(): void
    {
        Cache::flush();
        $calls = 0;
        $callback = function () use (&$calls) {
            $calls++;

            return null;
        };

        $this->assertNull(SoftFail::rememberNullable('catalog:test:null', $callback));
        $this->assertNull(SoftFail::rememberNullable('catalog:test:null', $callback));
        $this->assertSame(1, $calls);
    }
}

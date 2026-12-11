<?php

namespace Tests\Unit\Services\Media;

use App\Contracts\Media\HostResolverInterface;
use App\Services\Media\DnsHostResolver;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\RemoteImageDownloader;
use App\Services\Media\RemoteImageRateLimitedException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

class RemoteImageDownloaderTest extends TestCase
{
    use FakesRemoteImages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_descarga_la_imagen_si_el_host_resuelve_a_una_ip_publica(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['image.tmdb.org/*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);

        $path = app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/t/p/w780/a.jpg');

        Storage::disk('local')->assertExists($path);
    }

    public function test_rechaza_por_la_cabecera_una_imagen_con_demasiados_pixeles_y_borra_el_temporal(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['image.tmdb.org/*' => Http::response($this->fakeFlatPng(8000, 8000), 200, ['Content-Type' => 'image/png'])]);

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/t/p/w780/a.png'),
            ImageTooLargeException::class,
            'La imagen tiene demasiados píxeles: el máximo es de 25 megapíxeles.',
        );
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_acepta_una_imagen_justo_en_el_tope_de_pixeles(): void
    {
        config(['media.max_pixels' => 40 * 60]);
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['image.tmdb.org/*' => Http::response($this->fakePng(40, 60), 200, ['Content-Type' => 'image/png'])]);

        $path = app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/t/p/w780/a.png');

        Storage::disk('local')->assertExists($path);
    }

    public function test_rechaza_un_host_que_resuelve_a_una_ip_privada(): void
    {
        $this->fakeHostResolver('10.0.0.5');
        Http::fake();

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/t/p/w780/a.jpg'),
            RuntimeException::class,
        );
        Http::assertNothingSent();
    }

    public function test_rechaza_un_host_que_resuelve_a_loopback(): void
    {
        $this->fakeHostResolver('127.0.0.1');
        Http::fake();

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/t/p/w780/a.jpg'),
            RuntimeException::class,
        );
        Http::assertNothingSent();
    }

    public function test_rechaza_un_host_que_no_se_puede_resolver(): void
    {
        $this->fakeHostResolver(null);
        Http::fake();

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/t/p/w780/a.jpg'),
            RuntimeException::class,
        );
        Http::assertNothingSent();
    }

    public function test_rechaza_un_esquema_no_permitido(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake();

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('file:///etc/passwd'),
            RuntimeException::class,
        );
        Http::assertNothingSent();
    }

    public function test_por_defecto_resuelve_con_dns(): void
    {
        $resolver = app(HostResolverInterface::class);

        $this->assertInstanceOf(DnsHostResolver::class, $resolver);
        // Una IP literal no hace consulta DNS.
        $this->assertSame('127.0.0.1', $resolver->resolve('127.0.0.1'));
    }

    public function test_envia_el_user_agent_del_catalogo(): void
    {
        config(['catalog.user_agent' => 'KudosTest/1.0 (+https://kudos.test)']);
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['upload.wikimedia.org/*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);

        app(RemoteImageDownloader::class)->downloadToTemp('https://upload.wikimedia.org/wikipedia/commons/a/ab/Madrid.png');

        $requests = Http::recorded();
        $this->assertCount(2, $requests); // HEAD y GET
        foreach ($requests as [$request]) {
            $this->assertTrue($request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)'));
        }
    }

    public function test_acepta_cabeceras_en_minusculas_como_las_de_http2(): void
    {
        // upload.wikimedia.org (fotos de Commons) responde por HTTP/2 con las cabeceras en minúsculas.
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['upload.wikimedia.org/*' => Http::response($this->fakePng(), 200, ['content-type' => 'image/png', 'content-length' => '1024'])]);

        $path = app(RemoteImageDownloader::class)->downloadToTemp('https://upload.wikimedia.org/wikipedia/commons/a/ab/Madrid.png');

        Storage::disk('local')->assertExists($path);
    }

    public function test_un_429_lanza_la_excepcion_con_retry_after(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['upload.wikimedia.org/*' => Http::response('', 429, ['Retry-After' => '45'])]);

        try {
            app(RemoteImageDownloader::class)->downloadToTemp('https://upload.wikimedia.org/wikipedia/commons/a/ab/Madrid.png');
            $this->fail('Debía lanzar RemoteImageRateLimitedException.');
        } catch (RemoteImageRateLimitedException $e) {
            $this->assertSame(45, $e->retryAfter);
            $this->assertInstanceOf(RuntimeException::class, $e);
        }
    }

    public function test_un_429_sin_retry_after_numerico_lo_deja_en_null(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['upload.wikimedia.org/*' => Http::response('', 429, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT'])]);

        try {
            app(RemoteImageDownloader::class)->downloadToTemp('https://upload.wikimedia.org/wikipedia/commons/a/ab/Madrid.png');
            $this->fail('Debía lanzar RemoteImageRateLimitedException.');
        } catch (RemoteImageRateLimitedException $e) {
            $this->assertNull($e->retryAfter);
        }
    }

    public function test_las_descargas_de_wikimedia_cuentan_en_su_cuota(): void
    {
        RateLimiter::clear('catalog:wikimedia');
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);
        $downloader = app(RemoteImageDownloader::class);

        $downloader->downloadToTemp('https://image.tmdb.org/t/p/w780/a.jpg');
        $this->assertSame(0, RateLimiter::attempts('catalog:wikimedia'));

        // El HEAD y el GET de la foto cuentan cada uno.
        $downloader->downloadToTemp('https://upload.wikimedia.org/wikipedia/commons/a/a9/Foto.jpg');
        $this->assertSame(2, RateLimiter::attempts('catalog:wikimedia'));
    }
}

<?php

namespace Tests\Unit\Services\Media;

use App\Contracts\Media\HostResolverInterface;
use App\Services\Media\DnsHostResolver;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\RemoteImageDownloader;
use App\Services\Media\RemoteImageRateLimitedException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;
use Throwable;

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

    #[TestWith(['HEAD'])]
    #[TestWith(['GET'])]
    public function test_rechaza_una_redireccion_a_una_red_privada_sin_pedirla(string $method): void
    {
        $this->fakeHostResolver('8.8.8.8', ['interno.test' => '10.0.0.5']);
        Http::fake(fn (Request $request) => $request->method() === $method && $request->url() === 'https://image.tmdb.org/a.png'
            ? Http::response('', 302, ['Location' => 'http://interno.test/a.png'])
            : Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']));

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/a.png'),
            RuntimeException::class,
            'El host remoto no es accesible o es una red privada.',
        );
        Http::assertSent(fn (Request $request) => $request->method() === $method);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'interno.test'));
    }

    public function test_rechaza_una_redireccion_con_un_esquema_no_permitido(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['*' => Http::response('', 302, ['Location' => 'ftp://image.tmdb.org/a.png'])]);

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/a.png'),
            Throwable::class,
            'ftp',
        );
        Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'ftp:'));
    }

    public function test_deja_de_seguir_redirecciones_al_llegar_al_maximo(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        $requests = 0;
        Http::fake(function () use (&$requests) {
            $requests++;

            return Http::response('', 302, ['Location' => "/{$requests}.png"]);
        });

        $this->assertThrows(
            fn () => app(RemoteImageDownloader::class)->downloadToTemp('https://image.tmdb.org/a.png'),
            Throwable::class,
            'redirects',
        );
        $this->assertSame(4, $requests); // la inicial y tres saltos, todos en el HEAD
    }

    #[TestWith(['https://commons.wikimedia.org/wiki/Special:FilePath/Foto.png', 'https://upload.wikimedia.org/a/ab/Foto.png', 'https://upload.wikimedia.org/a/ab/Foto.png'])]
    #[TestWith(['https://image.tmdb.org/t/p/a.png', '../b.png', 'https://image.tmdb.org/t/b.png'])]
    public function test_descarga_la_imagen_tras_una_redireccion_permitida(string $url, string $location, string $target): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake([
            $url => Http::response('', 302, ['Location' => $location]),
            $target => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']),
        ]);

        $path = app(RemoteImageDownloader::class)->downloadToTemp($url);

        $this->assertSame($this->fakePng(), Storage::disk('local')->get($path));
        $this->assertSame(
            ["HEAD {$url}", "HEAD {$target}", "GET {$url}", "GET {$target}"],
            Http::recorded()->map(fn (array $pair) => $pair[0]->method().' '.$pair[0]->url())->all(),
        );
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

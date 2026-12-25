<?php

namespace Tests\Unit\Services\Media;

use App\Services\Media\DnsHostResolver;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\RemoteImageDownloader;
use App\Services\Media\RemoteImageException;
use App\Services\Media\RemoteImageRateLimitedException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

class RemoteImageDownloaderTest extends TestCase
{
    use FakesRemoteImages;

    private const UNAVAILABLE = 'No se ha podido descargar la imagen de esa dirección. Comprueba que se abre en el navegador o sube el archivo.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function download(string $url = 'https://image.tmdb.org/a.png'): string
    {
        return app(RemoteImageDownloader::class)->downloadToTemp($url);
    }

    #[TestWith(['image/png'])]
    #[TestWith(['IMAGE/PNG; charset=binary'])]
    public function test_descarga_la_imagen_si_el_host_resuelve_a_una_ip_publica(string $contentType): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['image.tmdb.org/*' => Http::response($this->fakePng(), 200, ['Content-Type' => $contentType])]);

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

    /** El tipo lo decide la cabecera, aunque la URL termine en una extensión de imagen. */
    #[TestWith(['image/svg+xml'])]
    #[TestWith(['text/html; charset=utf-8'])]
    #[TestWith(['application/octet-stream'])]
    #[TestWith([''])]
    public function test_rechaza_un_tipo_no_permitido_aunque_la_url_sea_de_una_imagen(string $contentType): void
    {
        $this->assertDownloadRejected(
            Http::response($this->fakePng(), 200, ['Content-Type' => $contentType]),
            'La dirección no lleva a una imagen jpeg, png o webp.',
        );
    }

    public function test_rechaza_un_contenido_que_no_es_la_imagen_que_declara(): void
    {
        $this->assertDownloadRejected(
            Http::response('<html></html>', 200, ['Content-Type' => 'image/png']),
            'La dirección no lleva a una imagen jpeg, png o webp.',
        );
    }

    /** Http::fake() no pasa por curl: aquí se llama a mano a lo que curl llama durante la descarga. */
    #[TestWith(['text/html', 0, 0, 'La dirección no lleva a una imagen jpeg, png o webp.'], 'tipo de la cabecera')]
    #[TestWith(['image/png', 1001, 0, 'La imagen de esa dirección supera el tamaño máximo permitido.'], 'peso declarado')]
    #[TestWith(['image/png', 0, 1001, 'La imagen de esa dirección supera el tamaño máximo permitido.'], 'peso recibido')]
    #[TestWith(['image/png', 1000, 1000, null], 'permitida')]
    public function test_corta_la_descarga_sin_esperar_al_final(string $contentType, int $total, int $downloaded, ?string $message): void
    {
        config(['media.max_upload_size' => 1000]);
        $this->fakeHostResolver();
        Http::fake(function (Request $request, array $options) use ($contentType, $total, $downloaded) {
            $response = new Response(200, ['Content-Type' => $contentType]);
            try {
                $options['on_headers']($response);
            } catch (RemoteImageException $e) {
                throw new RequestException('on_headers', $request->toPsrRequest(), $response, $e); // como Guzzle
            }
            $options['progress']($total, $downloaded);

            return Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']);
        });

        $message === null
            ? $this->download()
            : $this->assertThrows(fn () => $this->download(), RemoteImageException::class, $message);
        $this->assertCount($message === null ? 1 : 0, Storage::disk('local')->allFiles());
    }

    private function assertDownloadRejected(PromiseInterface $response, string $message): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['image.tmdb.org/*' => $response]);

        $this->assertThrows(fn () => $this->download(), RemoteImageException::class, $message);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith(['10.0.0.5'], 'privada')]
    #[TestWith(['127.0.0.1'], 'loopback')]
    #[TestWith(['169.254.1.1'], 'enlace local')]
    #[TestWith(['100.64.0.1'], 'operadora')]
    #[TestWith(['192.0.0.8'], 'protocolos')]
    #[TestWith(['198.18.0.1'], 'pruebas de rendimiento')]
    #[TestWith(['224.0.0.1'], 'multidifusión')]
    #[TestWith(['255.255.255.255'], 'difusión')]
    #[TestWith(['2606:4700:4700::1111'], 'IPv6')]
    #[TestWith(['0x08080808'], 'otro formato')]
    #[TestWith([null], 'sin resolver')]
    public function test_rechaza_un_host_sin_una_ipv4_publica(?string $ip): void
    {
        $this->fakeHostResolver($ip);

        $this->assertRejectedWithoutRequest('https://image.tmdb.org/a.png', self::UNAVAILABLE);
    }

    #[TestWith(['file:///etc/passwd'])]
    #[TestWith(['ftp://image.tmdb.org/a.png'])]
    #[TestWith(['https://image.tmdb.org:8443/a.png'])]
    #[TestWith(['http://image.tmdb.org:22/a.png'])]
    public function test_solo_admite_http_y_https_en_sus_puertos(string $url): void
    {
        $this->fakeHostResolver();

        $this->assertRejectedWithoutRequest($url, 'La dirección de la imagen no es válida: debe empezar por http:// o https:// y no indicar un puerto.');
    }

    private function assertRejectedWithoutRequest(string $url, string $message): void
    {
        Http::fake();

        $this->assertThrows(fn () => $this->download($url), RemoteImageException::class, $message);
        Http::assertNothingSent();
    }

    /** La IP validada es la de la conexión, y el host se resuelve una sola vez por petición. */
    public function test_cada_peticion_se_conecta_a_la_ip_que_se_ha_validado(): void
    {
        $this->mock(DnsHostResolver::class, function (MockInterface $mock) {
            $mock->shouldReceive('resolve')->once()->with('commons.wikimedia.org')->andReturn('8.8.8.8');
            $mock->shouldReceive('resolve')->once()->with('upload.wikimedia.org')->andReturn('9.9.9.9');
        });
        $connections = [];
        Http::fake(function (Request $request, array $options) use (&$connections) {
            $this->assertArrayNotHasKey('stream', $options);
            $connections[$request->url()] = $options['curl'][CURLOPT_CONNECT_TO];

            return count($connections) === 1
                ? Http::response('', 302, ['Location' => 'https://upload.wikimedia.org/a.png'])
                : Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']);
        });

        $this->download('http://commons.wikimedia.org/a.png');

        $this->assertSame([
            'http://commons.wikimedia.org/a.png' => ['::8.8.8.8:'],
            'https://upload.wikimedia.org/a.png' => ['::9.9.9.9:'],
        ], $connections);
    }

    #[TestWith(['https://interno.test/a.png'], 'red privada')]
    #[TestWith(['http://image.tmdb.org/b.png'], 'de https a http')]
    #[TestWith(['ftp://image.tmdb.org/a.png'], 'otro esquema')]
    #[TestWith(['https://image.tmdb.org:8443/a.png'], 'otro puerto')]
    #[TestWith(['http://'], 'mal escrita')]
    public function test_rechaza_una_redireccion_no_permitida_sin_pedirla(string $location): void
    {
        $this->fakeHostResolver('8.8.8.8', ['interno.test' => '10.0.0.5']);
        Http::fake(['*' => Http::response('', 302, ['Location' => $location])]);

        $this->assertThrows(fn () => $this->download(), RemoteImageException::class);
        Http::assertNotSent(fn (Request $request) => $request->url() === $location);
    }

    public function test_deja_de_seguir_redirecciones_al_llegar_al_maximo(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        $requests = 0;
        Http::fake(function () use (&$requests) {
            $requests++;

            return Http::response('', 302, ['Location' => "/{$requests}.png"]);
        });

        $this->assertThrows(fn () => $this->download(), RemoteImageException::class, self::UNAVAILABLE);
        $this->assertSame(4, $requests); // la inicial y tres saltos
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
            ["GET {$url}", "GET {$target}"],
            Http::recorded()->map(fn (array $pair) => $pair[0]->method().' '.$pair[0]->url())->all(),
        );
    }

    public function test_por_defecto_resuelve_con_dns(): void
    {
        // Una IP literal no hace consulta DNS.
        $this->assertSame('127.0.0.1', app(DnsHostResolver::class)->resolve('127.0.0.1'));
    }

    public function test_envia_el_user_agent_del_catalogo(): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['upload.wikimedia.org/*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);

        app(RemoteImageDownloader::class)->downloadToTemp('https://upload.wikimedia.org/wikipedia/commons/a/ab/Madrid.png');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)'));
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

    #[TestWith(['https://upload.wikimedia.org/wikipedia/commons/a/a9/Foto.jpg', 'catalog:wikimedia'])]
    #[TestWith(['https://coverartarchive.org/release-group/760dd50e-70a3-38b9-8491-14497d2a59a1/front-500', 'catalog:cover-art-archive'])]
    public function test_la_descarga_cuenta_en_el_limite_de_su_fuente(string $url, string $rateLimitKey): void
    {
        $this->fakeHostResolver('8.8.8.8');
        Http::fake(['*' => fn () => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);

        $this->download('https://image.tmdb.org/t/p/w780/a.jpg');
        $this->assertSame(0, RateLimiter::attempts($rateLimitKey));

        $this->download($url);
        $this->assertSame(1, RateLimiter::attempts($rateLimitKey));
    }
}

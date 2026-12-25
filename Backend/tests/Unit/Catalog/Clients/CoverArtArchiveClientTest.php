<?php

namespace Tests\Unit\Catalog\Clients;

use App\Catalog\Clients\CoverArtArchiveClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class CoverArtArchiveClientTest extends TestCase
{
    private const MBID = '760dd50e-70a3-38b9-8491-14497d2a59a1';

    private const COVER = 'https://coverartarchive.org/release-group/'.self::MBID.'/front-500';

    protected function setUp(): void
    {
        parent::setUp();

        // Tiempo congelado y sincronizado con las esperas: el límite avanza el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_devuelve_la_portada_reducida_sin_seguir_la_redireccion(): void
    {
        Http::fake(function (Request $request, array $options) {
            $this->assertFalse($options['allow_redirects']);

            return Http::response('', 307, ['Location' => 'https://archive.org/download/portada.jpg']);
        });

        $this->assertSame(self::COVER, app(CoverArtArchiveClient::class)->frontCoverUrl(self::MBID));
        Http::assertSent(fn (Request $request) => $request->url() === self::COVER
            && $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)'));
    }

    public function test_un_album_sin_portada_devuelve_null(): void
    {
        Http::fake(['coverartarchive.org/*' => Http::response('', 404)]);

        $this->assertNull(app(CoverArtArchiveClient::class)->frontCoverUrl(self::MBID));
    }

    public function test_un_fallo_persistente_no_se_toma_por_un_album_sin_portada(): void
    {
        Http::fake(['coverartarchive.org/*' => Http::response('', 500)]);

        $this->expectException(RequestException::class);

        app(CoverArtArchiveClient::class)->frontCoverUrl(self::MBID);
    }

    public function test_respeta_una_peticion_por_segundo(): void
    {
        Http::fake(['coverartarchive.org/*' => Http::response('', 307)]);
        $client = app(CoverArtArchiveClient::class);

        $client->frontCoverUrl(self::MBID);
        $client->frontCoverUrl(self::MBID);

        Sleep::assertSleptTimes(1);
    }
}

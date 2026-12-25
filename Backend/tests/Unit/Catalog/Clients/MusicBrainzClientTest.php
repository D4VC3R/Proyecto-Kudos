<?php

namespace Tests\Unit\Catalog\Clients;

use App\Catalog\Clients\MusicBrainzClient;
use App\Catalog\Clients\SourceBusyException;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\LoadsFixtures;
use Tests\TestCase;

class MusicBrainzClientTest extends TestCase
{
    use LoadsFixtures;

    private const MBID = '760dd50e-70a3-38b9-8491-14497d2a59a1';

    protected function setUp(): void
    {
        parent::setUp();

        // Tiempo congelado y sincronizado con las esperas: el límite avanza el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_pide_el_album_con_el_user_agent_del_catalogo_y_sin_las_etiquetas(): void
    {
        Http::fake(['musicbrainz.org/*' => Http::response($this->fixture('catalog/musicbrainz/release-group-la-ley-innata.json'))]);

        $album = app(MusicBrainzClient::class)->releaseGroup(self::MBID);

        $this->assertSame('La ley innata', $album['title']);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://musicbrainz.org/ws/2/release-group/'.self::MBID.'?')
            && $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)')
            && $request['inc'] === 'artist-credits'
            && $request['fmt'] === 'json');
    }

    public function test_un_album_que_no_existe_devuelve_null(): void
    {
        Http::fake(['musicbrainz.org/*' => Http::response(['error' => 'Not Found'], 404)]);

        $this->assertNull(app(MusicBrainzClient::class)->releaseGroup(self::MBID));
    }

    public function test_deja_dos_segundos_entre_peticiones(): void
    {
        Http::fake(['musicbrainz.org/*' => Http::response($this->fixture('catalog/musicbrainz/release-group-la-ley-innata.json'))]);
        $client = app(MusicBrainzClient::class);

        $client->releaseGroup(self::MBID);
        $client->releaseGroup(self::MBID);

        Sleep::assertSleptTimes(1);
        Sleep::assertSlept(fn (CarbonInterval $wait) => (int) $wait->totalSeconds === 2);
    }

    #[TestWith([503])]
    #[TestWith([429])]
    public function test_saturado_lo_avisa_sin_repetir_la_peticion_ni_esperar(int $status): void
    {
        Http::fake(['musicbrainz.org/*' => Http::response(['error' => 'busy'], $status, ['Retry-After' => '1'])]);

        $this->assertThrows(fn () => app(MusicBrainzClient::class)->releaseGroup(self::MBID), SourceBusyException::class);

        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    #[TestWith(['Extremoduro: "La ley innata"', 'extremoduro la ley innata'])]
    #[TestWith(['AC/DC (live) AND NOT x*', 'ac dc live and not x'])]
    public function test_busca_las_palabras_sin_la_sintaxis_de_lucene(string $text, string $words): void
    {
        Http::fake(['musicbrainz.org/*' => Http::response($this->fixture('catalog/musicbrainz/search-la-ley-innata.json'))]);

        $albums = app(MusicBrainzClient::class)->searchAlbums($text, 3);

        $this->assertSame(['La ley innata', 'Extremoduro', 'La ley de la ley'], array_column($albums, 'title'));
        Http::assertSent(fn (Request $request) => $request['query'] === "(releasegroup:({$words}) OR artist:({$words})) AND primarytype:album"
            && $request['limit'] === 3);
    }

    public function test_una_busqueda_sin_palabras_no_hace_peticiones(): void
    {
        Http::fake();

        $this->assertSame([], app(MusicBrainzClient::class)->searchAlbums('***', 3));
        Http::assertNothingSent();
    }
}

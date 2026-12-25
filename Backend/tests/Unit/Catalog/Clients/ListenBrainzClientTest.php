<?php

namespace Tests\Unit\Catalog\Clients;

use App\Catalog\Clients\ListenBrainzClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ListenBrainzClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tiempo congelado y sincronizado con las esperas: el límite avanza el reloj en lugar de girar en vacío.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_pide_los_oyentes_de_mil_en_mil_y_respeta_su_limite(): void
    {
        // El primero de cada petición no tiene datos: ListenBrainz lo devuelve con null.
        Http::fake(['api.listenbrainz.org/*' => fn (Request $request) => Http::response(array_map(
            fn (string $mbid, int $i) => ['release_group_mbid' => $mbid, 'total_listen_count' => $i ? 900 : null, 'total_user_count' => $i ? 50 : null],
            $request['release_group_mbids'],
            array_keys($request['release_group_mbids']),
        ))]);
        $mbids = array_map(fn (int $i) => "mbid-{$i}", range(0, 2499));

        $listeners = app(ListenBrainzClient::class)->listeners($mbids);

        $this->assertSame($mbids, array_keys($listeners));
        $this->assertSame([0, 50, 0, 50], [$listeners['mbid-0'], $listeners['mbid-1'], $listeners['mbid-1000'], $listeners['mbid-2499']]);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.listenbrainz.org/1/popularity/release-group'
            && $request->hasHeader('User-Agent', 'KudosTest/1.0 (+https://kudos.test)'));
        Sleep::assertSleptTimes(1); // 2 peticiones por segundo
    }
}

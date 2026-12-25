<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/** Cliente de ListenBrainz (sin clave, fuentes-externas §4): solo la popularidad de los álbumes. */
final class ListenBrainzClient
{
    use ThrottlesRequests;

    private const POPULARITY_URL = 'https://api.listenbrainz.org/1/popularity/release-group';

    /** Álbumes por petición. */
    private const CHUNK = 1000;

    /**
     * Oyentes de cada álbum; 0 los que ListenBrainz no conoce.
     *
     * @param  list<string>  $mbids
     * @return array<string, int> MBID => oyentes
     *
     * @throws RequestException ante un 429/5xx persistente u otro estado de error
     * @throws ConnectionException si no hay conexión tras los reintentos
     */
    public function listeners(array $mbids): array
    {
        $listeners = [];

        foreach (array_chunk($mbids, self::CHUNK) as $chunk) {
            $rows = $this->throttledRequest('catalog:listenbrainz', config('catalog.providers.listenbrainz.rate_per_second'), 1)
                ->post(self::POPULARITY_URL, ['release_group_mbids' => $chunk])
                ->throw()
                ->json();

            $listeners += array_map(intval(...), array_column($rows, 'total_user_count', 'release_group_mbid'));
        }

        return $listeners;
    }
}

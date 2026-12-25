<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/** Cliente de Cover Art Archive (sin clave, fuentes-externas §4): la dirección de la portada de un álbum. */
final class CoverArtArchiveClient
{
    use ThrottlesRequests;

    /** También cuenta la descarga de la portada (RemoteImageDownloader). */
    public const RATE_LIMIT_KEY = 'catalog:cover-art-archive';

    public const HOST = 'coverartarchive.org';

    /**
     * Portada a 500 px, o null si el álbum no tiene. Responde con una redirección a archive.org, que no se sigue: su
     * destino cambia de servidor, y la imagen la descarga después DownloadItemImagesJob.
     *
     * @throws RequestException ante un 429/5xx persistente u otro estado de error
     * @throws ConnectionException si no hay conexión tras los reintentos
     */
    public function frontCoverUrl(string $mbid): ?string
    {
        $url = 'https://'.self::HOST."/release-group/{$mbid}/front-500";

        $response = $this->throttledRequest(self::RATE_LIMIT_KEY, config('catalog.providers.cover_art_archive.rate_per_second'), 1)
            ->withoutRedirecting()
            ->get($url);

        if ($response->notFound()) {
            return null;
        }

        $response->throw();

        return $url;
    }
}

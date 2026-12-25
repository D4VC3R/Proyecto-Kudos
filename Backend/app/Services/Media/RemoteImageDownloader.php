<?php

namespace App\Services\Media;

use App\Catalog\Clients\CoverArtArchiveClient;
use App\Catalog\Clients\RetryPolicy;
use App\Catalog\Clients\UsesWikimediaQuota;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Throwable;

/**
 * Servicio encargado de descargar imágenes remotas a un almacenamiento temporal, con validaciones de seguridad y formato.
 */
class RemoteImageDownloader
{
    use UsesWikimediaQuota;

    /** Hosts de las fotos de Commons: la página del archivo y el servidor de subidas. */
    private const WIKIMEDIA_HOSTS = ['commons.wikimedia.org', 'upload.wikimedia.org'];

    /** Special:FilePath de Commons necesita dos, y tres si la URL llega por http. */
    private const MAX_REDIRECTS = 3;

    public function __construct(private readonly DnsHostResolver $hostResolver) {}

    /**
     * Descarga una imagen desde una URL remota a un almacenamiento temporal, validando su formato, su tamaño y sus píxeles.
     *
     * @param  string  $url  La URL de la imagen remota a descargar.
     * @return string La ruta de la imagen en el disco temporal.
     *
     * @throws RemoteImageRateLimitedException Si el servidor responde 429 (lleva el Retry-After).
     * @throws ImageTooLargeException Si la imagen supera el tope de píxeles de `media.max_pixels`.
     * @throws RemoteImageException Si la URL no es válida, no se puede descargar o no es una imagen permitida.
     */
    public function downloadToTemp(string $url): string
    {
        // La descarga cuenta en el límite de su fuente, igual que las peticiones a su API.
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (in_array($host, self::WIKIMEDIA_HOSTS, true)) {
            $this->throttleWikimedia();
        } elseif ($host === CoverArtArchiveClient::HOST) {
            $this->throttle(CoverArtArchiveClient::RATE_LIMIT_KEY, config('catalog.providers.cover_art_archive.rate_per_second'), 1);
        }

        $disk = Storage::disk(TemporaryUploadStore::DISK);
        $disk->makeDirectory(TemporaryUploadStore::DIR);
        $tempPath = TemporaryUploadStore::DIR.'/'.Str::uuid()->toString().'.tmp';

        try {
            $this->download($url, $disk->path($tempPath));
        } catch (Throwable $e) {
            $disk->delete($tempPath);

            throw $e;
        }

        return $tempPath;
    }

    private function download(string $url, string $absolutePath): void
    {
        try {
            $response = $this->client($absolutePath)->get($url);
        } catch (HttpClientException|GuzzleException|MalformedUriException $e) {
            // Lo que lanza `on_headers` llega envuelto por Guzzle y por Laravel.
            $cause = $e->getPrevious()?->getPrevious();

            throw $cause instanceof RemoteImageException ? $cause : new RemoteImageException(previous: $e);
        }

        if ($response->status() === 429) {
            throw new RemoteImageRateLimitedException(RetryPolicy::retryAfterSeconds($response));
        }

        if (! $response->successful()) {
            throw new RemoteImageException(previous: $response->toException());
        }

        $this->assertAllowedType($response->header('Content-Type'));
        $this->assertAllowedType((string) File::mimeType($absolutePath));

        // Antes de que nadie la decodifique: el peso no acota los píxeles (un PNG plano enorme pesa muy poco).
        if (ImagePixelLimit::exceeds($absolutePath)) {
            throw new ImageTooLargeException;
        }
    }

    /**
     * User-Agent identificativo (fuentes-externas §1.3): Wikimedia bloquea los genéricos (fotos de Commons).
     * El tipo y el peso cortan la descarga en cuanto se conocen. Sin `stream`, para que se use la IP validada.
     */
    private function client(string $absolutePath): PendingRequest
    {
        $maxBytes = config('media.max_upload_size');

        return Http::timeout(30)
            ->withUserAgent((string) config('catalog.user_agent'))
            ->withMiddleware(fn (callable $handler) => fn (RequestInterface $request, array $options) => $handler(
                $request,
                ['curl' => [CURLOPT_CONNECT_TO => ['::'.$this->publicIp($request->getUri()).':']]] + $options,
            ))
            ->withOptions([
                'sink' => $absolutePath,
                'decode_content' => false, // descomprimida podría superar el peso máximo
                'on_headers' => function (ResponseInterface $response) {
                    if ($response->getStatusCode() === 200) {
                        $this->assertAllowedType($response->getHeaderLine('Content-Type'));
                    }
                },
                'progress' => function (int $total, int $downloaded) use ($maxBytes) {
                    if (max($total, $downloaded) > $maxBytes) {
                        throw new RemoteImageException('La imagen de esa dirección supera el tamaño máximo permitido.');
                    }
                },
                'allow_redirects' => [
                    'max' => self::MAX_REDIRECTS,
                    'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) {
                        if ($request->getUri()->getScheme() === 'https' && $uri->getScheme() !== 'https') {
                            throw new RemoteImageException;
                        }
                    },
                ],
            ]);
    }

    /**
     * Verifica si un valor es una URL remota válida.
     *
     * @param  string  $value  El valor a verificar.
     * @return bool Retorna true si el valor es una URL remota válida, false en caso contrario.
     */
    public function isRemoteUrl(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /** @throws RemoteImageException Si el tipo no es el de una imagen permitida. */
    private function assertAllowedType(string $contentType): void
    {
        if (! in_array(strtolower(explode(';', $contentType)[0]), config('media.allowed_mimes'), true)) {
            throw new RemoteImageException('La dirección no lleva a una imagen jpeg, png o webp.');
        }
    }

    /**
     * IP pública del host. Se llama en cada petición, también en las redirecciones, y la conexión va a esa misma IP:
     * el host no se vuelve a resolver. El nombre original sigue en `Host` y en la validación del certificado.
     *
     * @throws RemoteImageException Si la URL no es válida o su host no tiene una IPv4 pública.
     */
    private function publicIp(UriInterface $uri): string
    {
        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '' || ! in_array($uri->getPort(), [null, 80, 443], true)) {
            throw new RemoteImageException('La dirección de la imagen no es válida: debe empezar por http:// o https:// y no indicar un puerto.');
        }

        $ip = $this->hostResolver->resolve($uri->getHost());

        // De 224 en adelante es multidifusión, que el filtro no descarta.
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) || (int) $ip >= 224) {
            throw new RemoteImageException;
        }

        return $ip;
    }
}

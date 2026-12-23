<?php

namespace App\Services\Media;

use App\Catalog\Clients\Concerns\UsesWikimediaQuota;
use App\Contracts\Media\HostResolverInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Servicio encargado de descargar imágenes remotas a un almacenamiento temporal, con validaciones de seguridad y formato.
 */
class RemoteImageDownloader
{
    use UsesWikimediaQuota;

    /** Hosts de las fotos de Commons: la página del archivo y el servidor de subidas. */
    private const WIKIMEDIA_HOSTS = ['commons.wikimedia.org', 'upload.wikimedia.org'];

    /** Special:FilePath de Commons necesita uno; el resto es margen para otros servidores de imágenes. */
    private const MAX_REDIRECTS = 3;

    public function __construct(private readonly HostResolverInterface $hostResolver) {}

    /**
     * Descarga una imagen desde una URL remota a un almacenamiento temporal, validando su formato, su tamaño y sus píxeles.
     * User-Agent identificativo (fuentes-externas §1.3): Wikimedia bloquea los genéricos (fotos de Commons).
     *
     * @param  string  $url  La URL de la imagen remota a descargar.
     * @param  string  $tempDisk  El disco de almacenamiento temporal donde se guardará la imagen descargada.
     * @param  string  $tempDir  El directorio dentro del disco temporal donde se guardará la imagen descargada.
     * @return string La ruta relativa dentro del disco temporal donde se guardó la imagen descargada.
     *
     * @throws RemoteImageRateLimitedException Si el servidor responde 429 (es una RuntimeException con el Retry-After).
     * @throws ImageTooLargeException Si la imagen supera el tope de píxeles de `media.max_pixels`.
     * @throws RuntimeException Si la URL es inválida, el recurso no es una imagen permitida, o si ocurre un error durante la descarga o validación.
     */
    public function downloadToTemp(string $url, string $tempDisk = 'local', string $tempDir = 'temp_uploads'): string
    {
        $this->assertSafeUrl($url);
        $maxBytes = config('media.max_upload_size');

        // Las fotos de Commons cuentan en la cuota compartida de Wikimedia, igual que sus peticiones a la API.
        if ($this->isWikimedia($url)) {
            $this->throttleWikimedia();
        }

        $head = $this->client(10)->head($url);
        if ($head->successful()) {
            $this->assertImageHeaders($head->headers(), $maxBytes);
        }

        Storage::disk($tempDisk)->makeDirectory($tempDir);
        $tempPath = $tempDir.'/'.Str::uuid()->toString().'.tmp';
        $absolutePath = Storage::disk($tempDisk)->path($tempPath);

        if ($this->isWikimedia($url)) {
            $this->throttleWikimedia();
        }

        $response = $this->client(30)->withOptions(['stream' => true])->get($url);

        if ($response->status() === 429) {
            throw new RemoteImageRateLimitedException($this->retryAfter($response->header('Retry-After')));
        }

        if (! $response->successful()) {
            throw new RuntimeException('No se pudo descargar la imagen.');
        }

        $this->assertMimeTypeOrExtension($response->header('Content-Type'), $url);

        $body = $response->getBody();
        $handle = fopen($absolutePath, 'wb');

        $bytes = 0;
        while (! $body->eof()) {
            $chunk = $body->read(8192);
            $bytes += strlen($chunk);

            if ($bytes > $maxBytes) {
                fclose($handle);
                @unlink($absolutePath);
                throw new RuntimeException('La imagen supera el máximo permitido.');
            }
            fwrite($handle, $chunk);
        }
        fclose($handle);

        // Antes de que nadie la decodifique: el peso no acota los píxeles (un PNG plano enorme pesa muy poco).
        if (ImagePixelLimit::exceeds($absolutePath)) {
            @unlink($absolutePath);
            throw new ImageTooLargeException;
        }

        return $tempPath;
    }

    /** Cliente del HEAD y del GET: cada redirección se valida igual que la URL inicial, antes de pedirse. */
    private function client(int $timeout): PendingRequest
    {
        return Http::timeout($timeout)
            ->withUserAgent((string) config('catalog.user_agent'))
            ->withOptions(['allow_redirects' => [
                'max' => self::MAX_REDIRECTS,
                'on_redirect' => fn (RequestInterface $request, ResponseInterface $response, UriInterface $uri) => $this->assertSafeUrl((string) $uri),
            ]]);
    }

    private function isWikimedia(string $url): bool
    {
        return in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), self::WIKIMEDIA_HOSTS, true);
    }

    /** Segundos de la cabecera Retry-After si son un entero positivo; null en cualquier otro caso (p. ej. una fecha). */
    private function retryAfter(string $header): ?int
    {
        $header = trim($header);

        return ctype_digit($header) && (int) $header > 0 ? (int) $header : null;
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

    /**
     * Valida los encabezados de una respuesta HTTP para asegurarse de que corresponden a una imagen permitida y no exceden el tamaño máximo.
     *
     * @param  array  $headers  Los encabezados de la respuesta HTTP a validar.
     * @param  int  $maxBytes  El tamaño máximo permitido en bytes para la imagen.
     *
     * @throws RuntimeException Si el recurso no es una imagen permitida o si supera el tamaño máximo permitido.
     */
    private function assertImageHeaders(array $headers, int $maxBytes): void
    {
        // Por HTTP/2 las cabeceras llegan en minúsculas (upload.wikimedia.org): se busca sin distinguir mayúsculas.
        $headers = array_change_key_case($headers, CASE_LOWER);
        $this->assertMimeType($headers['content-type'][0] ?? '');

        $contentLength = (int) ($headers['content-length'][0] ?? 0);
        if ($contentLength > 0 && $contentLength > $maxBytes) {
            throw new RuntimeException('El recurso remoto supera el máximo permitido.');
        }
    }

    /**
     * Valida que el tipo MIME de un recurso corresponda a uno de los formatos de imagen permitidos.
     *
     * @param  string  $contentType  El valor del encabezado Content-Type a validar.
     *
     * @throws RuntimeException Si el tipo MIME no es uno de los formatos de imagen permitidos.
     */
    private function assertMimeType(string $contentType): void
    {
        $cleanType = strtolower(explode(';', $contentType)[0]);
        if (! in_array($cleanType, config('media.allowed_mimes'), true)) {
            throw new RuntimeException('El recurso remoto no es un formato de imagen permitido (jpeg, png, webp).');
        }
    }

    /**
     * Valida que el tipo MIME sea válido, con fallback a extensión de archivo si el Content-Type es incorrecto.
     *
     * @param  string  $contentType  El valor del encabezado Content-Type a validar.
     * @param  string  $url  La URL del recurso para extraer la extensión como fallback.
     *
     * @throws RuntimeException Si ni el MIME type ni la extensión son válidos.
     */
    private function assertMimeTypeOrExtension(string $contentType, string $url): void
    {
        $cleanType = strtolower(explode(';', $contentType)[0]);

        // Si el Content-Type es válido, aceptar
        if (in_array($cleanType, config('media.allowed_mimes'), true)) {
            return;
        }

        // Fallback: validar por extensión del archivo
        $path = parse_url($url, PHP_URL_PATH);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $mimeMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];

        if (isset($mimeMap[$extension]) && in_array($mimeMap[$extension], config('media.allowed_mimes'), true)) {
            return;
        }

        throw new RuntimeException('El recurso remoto no es un formato de imagen permitido (jpeg, png, webp).');
    }

    /**
     * Valida que una URL sea segura para su uso, verificando su esquema, host y dirección IP.
     * La resolución del host la hace el HostResolverInterface inyectado (DnsHostResolver en producción).
     *
     * @param  string  $url  La URL a validar.
     *
     * @throws RuntimeException Si la URL es inválida, tiene un esquema no permitido, o si el host remoto no es accesible o pertenece a una red privada.
     */
    private function assertSafeUrl(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = strtolower(parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || ! $host) {
            throw new RuntimeException('URL inválida o esquema no permitido.');
        }

        $ip = $this->hostResolver->resolve($host);

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('El host remoto no es accesible o es una red privada.');
        }
    }
}

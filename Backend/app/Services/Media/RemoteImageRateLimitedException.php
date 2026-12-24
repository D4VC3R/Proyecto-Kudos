<?php

namespace App\Services\Media;

/**
 * El servidor de la imagen respondió 429. Lleva los segundos de Retry-After para que un job pueda reintentar cuando toca.
 */
final class RemoteImageRateLimitedException extends RemoteImageException
{
    public function __construct(public readonly ?int $retryAfter = null)
    {
        parent::__construct('El servidor de la imagen ha limitado las peticiones (429): prueba más tarde o sube el archivo.');
    }
}

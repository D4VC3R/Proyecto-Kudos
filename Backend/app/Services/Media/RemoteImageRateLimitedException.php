<?php

namespace App\Services\Media;

use RuntimeException;

/**
 * El servidor de la imagen respondió 429. Hereda de RuntimeException para que quien ya captura los fallos de
 * descarga siga igual, y lleva los segundos de Retry-After para que un job pueda reintentar cuando toca.
 */
final class RemoteImageRateLimitedException extends RuntimeException
{
    public function __construct(public readonly ?int $retryAfter = null)
    {
        parent::__construct('El servidor de la imagen ha limitado las peticiones (429).');
    }
}

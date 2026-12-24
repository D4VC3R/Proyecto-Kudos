<?php

namespace App\Services\Media;

use RuntimeException;
use Throwable;

/**
 * La imagen de una URL no se puede descargar o no se admite. El mensaje es para el usuario y no dice a qué dirección
 * resuelve el host; la causa va en `previous`.
 */
class RemoteImageException extends RuntimeException
{
    public function __construct(
        string $message = 'No se ha podido descargar la imagen de esa dirección. Comprueba que se abre en el navegador o sube el archivo.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}

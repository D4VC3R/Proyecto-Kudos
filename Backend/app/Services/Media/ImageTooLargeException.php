<?php

namespace App\Services\Media;

use RuntimeException;

/**
 * La imagen supera el tope de píxeles de `media.max_pixels`. Hereda de RuntimeException para que quien ya captura los
 * fallos de descarga siga igual; el flujo HTTP la convierte en un error de validación.
 */
final class ImageTooLargeException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(ImagePixelLimit::message());
    }
}

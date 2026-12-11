<?php

namespace App\Services\Media;

/**
 * Tope de píxeles de las imágenes de los usuarios. Se comprueba con getimagesize(), que lee solo la cabecera:
 * decodificar una imagen enorme para medirla ya agotaría la memoria que se quiere proteger.
 */
final class ImagePixelLimit
{
    /**
     * Si la imagen supera `media.max_pixels`. Un archivo cuya cabecera no se puede leer no se da por grande:
     * lo rechazará la validación del tipo o el procesado.
     */
    public static function exceeds(string $absolutePath): bool
    {
        $size = @getimagesize($absolutePath);

        if ($size === false) {
            return false;
        }

        return (int) config('media.max_pixels') < $size[0] * $size[1];
    }

    public static function message(): string
    {
        $megapixels = str_replace('.', ',', (string) round((int) config('media.max_pixels') / 1_000_000, 1));

        return "La imagen tiene demasiados píxeles: el máximo es de {$megapixels} megapíxeles.";
    }
}

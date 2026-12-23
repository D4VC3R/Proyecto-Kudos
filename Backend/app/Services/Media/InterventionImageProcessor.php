<?php

namespace App\Services\Media;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;
use Throwable;

/**
 * Convierte las imágenes a WebP con Intervention Image y extrae sus metadatos.
 */
class InterventionImageProcessor
{
    public function __construct(
        private readonly ImageManager $imageManager = new ImageManager(new Driver)
    ) {}

    /**
     * Decodifica la imagen una sola vez y la reduce a cada ancho, siempre sobre la misma instancia.
     *
     * @param  array<string, int>  $widths  Ancho de cada variante, de mayor a menor: cada una sale de la anterior.
     * @param  bool  $square  Recorta a un cuadrado en lugar de conservar la proporción.
     * @return array{images: array<string, string>, meta: array<string, mixed>} WebP de cada variante y metadatos de la original.
     *
     * @throws RuntimeException Si no se puede leer o convertir.
     */
    public function toWebp(string $sourcePath, array $widths, bool $square = false): array
    {
        try {
            $image = $this->imageManager->read($sourcePath);
            $meta = $this->dimensionsOf($image);
            $images = [];

            foreach ($widths as $name => $width) {
                $square ? $image->cover($width, $width) : $image->scaleDown(width: $width);
                $images[$name] = (string) $image->toWebp(80);
            }

            $meta['color'] = $this->dominantColor($image);
        } catch (Throwable $exception) {
            throw new RuntimeException('Falló la conversión de imagen a WebP.', 0, $exception);
        }

        return ['images' => $images, 'meta' => $meta];
    }

    /**
     * Dimensiones de una imagen de Intervention.
     *
     * @param  ImageInterface  $image  La instancia de imagen de la cual extraer los metadatos.
     * @return array Contiene 'width', 'height', 'orientation' y 'aspect_ratio'.
     */
    private function dimensionsOf(ImageInterface $image): array
    {
        $width = $image->width();
        $height = $image->height();

        $orientation = match (true) {
            $width > $height => 'landscape',
            $width < $height => 'portrait',
            default => 'square',
        };

        $aspectRatio = $height > 0 ? round($width / $height, 4) : 1;

        return [
            'width' => $width,
            'height' => $height,
            'orientation' => $orientation,
            'aspect_ratio' => $aspectRatio,
        ];
    }

    /**
     * Color dominante en hexadecimal: la media que deja reducir la imagen a 1×1 píxel.
     * Reduce la propia instancia, así que se llama cuando ya no hace falta. Clonarla para no tocarla copiaba el mapa
     * de bits entero y duplicaba el pico de memoria.
     */
    private function dominantColor(ImageInterface $image): string
    {
        return $image->resize(1, 1)->pickColor(0, 0)->toHex();
    }
}

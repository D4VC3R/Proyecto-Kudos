<?php

namespace App\Services\Media;

/**
 * Genera las variantes de las imágenes de ítems y los avatares, y las guarda en el disco público.
 */
class MediaManager
{
    public function __construct(
        private readonly InterventionImageProcessor $processor,
        private readonly MediaStorage $storage,
    ) {}

    /**
     * @param  string  $sourcePath  Ruta absoluta de la imagen original.
     * @param  string|null  $filename  Nombre base de las variantes, sin extensión; si falta, uno único.
     * @return array{variants: array{thumb: string, banner: string}, meta: array<string, mixed>} Los metadatos son los de la original.
     */
    public function processItemVariants(string $sourcePath, string $directory, ?string $filename = null): array
    {
        $base = "{$directory}/".($filename ?? uniqid('', true));
        $variants = ['thumb' => "{$base}-thumb.webp", 'banner' => "{$base}-banner.webp"];

        ['images' => $images, 'meta' => $meta] = $this->processor->toWebp($sourcePath, ['banner' => 1280, 'thumb' => 400]);

        foreach ($variants as $name => $path) {
            $this->storage->put($path, $images[$name]);
        }

        return ['variants' => $variants, 'meta' => $meta];
    }

    /** Recorta el avatar a un cuadrado de 256 px y devuelve su ruta en el disco público. */
    public function processAvatar(string $sourcePath, string $directory): string
    {
        $path = "{$directory}/avatar-".uniqid('', true).'.webp';

        $this->storage->put($path, $this->processor->toWebp($sourcePath, ['avatar' => 256], square: true)['images']['avatar']);

        return $path;
    }
}

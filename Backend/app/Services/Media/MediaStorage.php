<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Guarda, mueve y borra las imágenes ya procesadas, en el disco `public`.
 */
class MediaStorage
{
    public const DISK = 'public';

    /** @throws RuntimeException Si no se pudo guardar. */
    public function put(string $path, string $contents): void
    {
        if (! Storage::disk(self::DISK)->put($path, $contents, 'public')) {
            throw new RuntimeException("No se pudo guardar la imagen {$path}.");
        }
    }

    /** @throws RuntimeException Si no se pudo mover. */
    public function move(string $from, string $to): void
    {
        if (! Storage::disk(self::DISK)->move($from, $to)) {
            throw new RuntimeException("No se pudo mover la imagen {$from}.");
        }
    }

    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }
}

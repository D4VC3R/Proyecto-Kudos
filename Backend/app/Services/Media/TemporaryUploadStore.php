<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Único punto donde el flujo HTTP escribe en `temp_uploads`: los jobs de imagen leen de aquí y borran el archivo al terminar.
 */
class TemporaryUploadStore
{
    public const DISK = 'local';

    public const DIR = 'temp_uploads';

    /**
     * Entrada para los jobs de imagen: la URL tal cual o la ruta del archivo subido en el disco temporal.
     *
     * @param  mixed  $input  Archivo subido, URL o vacío.
     * @return string|null La entrada lista para el job, o null si no hay nada que procesar.
     */
    public function resolve(mixed $input): ?string
    {
        if ($input instanceof UploadedFile) {
            $path = Storage::disk(self::DISK)->putFile(self::DIR, $input);

            return is_string($path) && $path !== '' ? $path : null;
        }

        return is_string($input) && $input !== '' ? $input : null;
    }
}

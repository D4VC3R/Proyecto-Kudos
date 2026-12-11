<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Único punto donde el flujo HTTP escribe en `temp_uploads`: los jobs de imagen leen de aquí y borran el archivo al terminar.
 * Las URL se descargan aquí, antes de escribir nada en la base de datos, para que una imagen demasiado grande se
 * rechace con un error de validación y no a medias.
 */
class TemporaryUploadStore
{
    public const DISK = 'local';

    public const DIR = 'temp_uploads';

    public function __construct(private readonly RemoteImageDownloader $downloader) {}

    /**
     * Entrada para los jobs de imagen: la ruta en el disco temporal del archivo subido o de la imagen descargada.
     *
     * @param  mixed  $input  Archivo subido, URL o vacío.
     * @return string|null La ruta lista para el job, o null si no hay nada que procesar.
     *
     * @throws ImageTooLargeException Si la imagen de la URL supera el tope de píxeles.
     * @throws RuntimeException Si la URL no se puede descargar o no es una imagen permitida.
     */
    public function resolve(mixed $input): ?string
    {
        if ($input instanceof UploadedFile) {
            $path = Storage::disk(self::DISK)->putFile(self::DIR, $input);

            return is_string($path) && $path !== '' ? $path : null;
        }

        if (! is_string($input) || $input === '') {
            return null;
        }

        return $this->downloader->isRemoteUrl($input)
            ? $this->downloader->downloadToTemp($input, self::DISK, self::DIR)
            : $input;
    }

    /** Borra un temporal que ya no va a llegar al job (p. ej. si falla la escritura que lo precede). */
    public function discard(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}

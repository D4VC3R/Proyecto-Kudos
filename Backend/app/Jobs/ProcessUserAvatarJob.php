<?php

namespace App\Jobs;

use App\Contracts\Media\MediaStorageInterface;
use App\Models\User;
use App\Services\Media\MediaManager;
use App\Services\Media\RemoteImageDownloader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Job encargado de procesar el avatar de un usuario.
 * Este job trata de descargar la imagen del avatar (si es una URL remota), procesarla (redimensionar, generar variantes, etc.)
 * y almacenarla en el sistema de archivos, actualizando el perfil del usuario con la ruta del avatar procesado.
 */
class ProcessUserAvatarJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const TEMP_DISK = 'local';

    private const TEMP_DIR = 'temp_uploads';

    public function __construct(
        public User $user,
        public string $avatarInput,
    ) {}

    /**
     * Maneja la lógica principal del job:
     * - Refresca la instancia del usuario para asegurarse de tener los datos más recientes.
     * - Verifica si el input del avatar no está vacío, si es una URL remota, intenta descargarla a un directorio temporal.
     * - Procesa la imagen del avatar utilizando el MediaManager y almacena el resultado en el sistema de archivos.
     * - Actualiza el perfil del usuario con la ruta del avatar procesado, creando un perfil si no existe (no deberia de pasar).
     * - Borra el avatar anterior, solo cuando el nuevo ya está guardado.
     */
    public function handle(
        RemoteImageDownloader $downloader,
        MediaManager $mediaManager,
        MediaStorageInterface $storage,
    ): void {
        $user = $this->user->fresh(['profile']);

        if (! $user) {
            return;
        }

        $input = trim($this->avatarInput);
        if ($input === '') {
            return;
        }

        $tempPath = $downloader->isRemoteUrl($input)
            ? $downloader->downloadToTemp($input, self::TEMP_DISK, self::TEMP_DIR)
            : $input;

        // El temporal se borra también si el procesado falla; si no, se quedaría para siempre en el disco local.
        try {
            $absoluteTempPath = Storage::disk(self::TEMP_DISK)->path($tempPath);
            $avatarData = $mediaManager->processAvatar($absoluteTempPath, 'avatars/'.$user->id);
        } finally {
            $storage->delete(self::TEMP_DISK, $tempPath);
        }

        $storedPath = $avatarData['path'];

        // El perfil se bloquea para leer el avatar anterior y sustituirlo de una vez: con dos cambios
        // a la vez, cada job borra solo el avatar que ha sustituido él.
        DB::transaction(function () use ($user, $storedPath, $storage) {
            $profile = $user->profile()->lockForUpdate()->first();

            if (! $profile) {
                $user->profile()->create(['avatar' => $storedPath]);

                return;
            }

            $previousPath = $profile->avatar;
            $profile->update(['avatar' => $storedPath]);

            if ($this->isOwnStoredAvatar($user, $previousPath) && $previousPath !== $storedPath) {
                // Después del commit: si la transacción se deshiciera, el perfil seguiría apuntando al anterior.
                DB::afterCommit(fn () => $storage->delete('public', $previousPath));
            }
        });
    }

    /**
     * Solo se borra lo que este job guarda (`avatars/{id}/…` en el disco `public`): nunca una URL ni el fichero de otra cuenta.
     */
    private function isOwnStoredAvatar(User $user, ?string $path): bool
    {
        return is_string($path) && str_starts_with($path, 'avatars/'.$user->id.'/');
    }
}

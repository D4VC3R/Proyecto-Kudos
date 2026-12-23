<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Media\MediaManager;
use App\Services\Media\MediaStorage;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Convierte el avatar temporal en el definitivo, lo guarda en el perfil y borra el anterior.
 */
class ProcessUserAvatarJob implements ShouldQueue
{
    use Queueable;

    /** @param  string  $avatarInput  Ruta que devuelve TemporaryUploadStore::resolve(). */
    public function __construct(
        public User $user,
        public string $avatarInput,
    ) {}

    public function handle(MediaManager $mediaManager, MediaStorage $storage, TemporaryUploadStore $uploads): void
    {
        $user = $this->user->fresh(['profile']);

        if (! $user) {
            return;
        }

        try {
            $storedPath = $mediaManager->processAvatar(
                Storage::disk(TemporaryUploadStore::DISK)->path($this->avatarInput),
                'avatars/'.$user->id,
            );
        } finally {
            // También si el procesado falla; si no, se quedaría para siempre en el disco local.
            $uploads->discard($this->avatarInput);
        }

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
                DB::afterCommit(fn () => $storage->delete($previousPath));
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

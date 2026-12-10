<?php

namespace App\Actions;

use App\Jobs\ProcessUserAvatarJob;
use App\Models\Profile;
use App\Models\User;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acción para actualizar el perfil del usuario: nombre de usuario, datos del perfil y avatar.
 */
class UpdateProfileAction
{
    public function __construct(protected TemporaryUploadStore $uploads) {}

    /**
     * Actualiza el usuario y su perfil en una transacción y procesa el avatar después.
     *
     * @param  User  $user  El usuario autenticado.
     * @param  array  $data  Los datos validados; `avatar` puede ser un archivo subido o una URL.
     * @return Profile El perfil actualizado.
     *
     * @throws ValidationException si el nombre de usuario ya está en uso.
     * @throws \Throwable
     */
    public function execute(User $user, array $data): Profile
    {
        $avatar = $this->uploads->resolve($data['avatar'] ?? null);
        unset($data['avatar']);

        DB::transaction(function () use ($user, $data) {
            if (array_key_exists('username', $data)) {
                try {
                    $user->forceFill(['username' => $data['username']])->save();
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['username' => 'Ese nombre de usuario ya está en uso.']);
                }
                unset($data['username']);
            }

            $user->profile->update($data);
        });

        // Fuera de la transacción: procesar la imagen es lento y no debe retener las filas.
        if ($avatar !== null) {
            ProcessUserAvatarJob::dispatchSync($user, $avatar);
        }

        return $user->profile->fresh();
    }
}

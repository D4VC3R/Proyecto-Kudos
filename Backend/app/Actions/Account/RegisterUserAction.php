<?php

namespace App\Actions\Account;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Da de alta a un usuario con su rol base, su perfil y su código de recuperación.
 */
class RegisterUserAction
{
    /**
     * Todo va en una transacción, para que un fallo a medias no deje usuarios sin perfil o sin código.
     *
     * @param  array<string, mixed>  $data  Datos validados del registro (nombre de usuario y contraseña).
     * @return array{User, string} El usuario y su código de recuperación, que solo se ve en este momento.
     *
     * @throws ValidationException si otra petición se queda antes con el nombre de usuario.
     */
    public function execute(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $user = new User(['password' => Hash::make($data['password'])]);
            $user->username = $data['username'];
            // Constancia de la aceptación de la privacidad. No es asignable en masa: solo se escribe aquí.
            $user->privacy_accepted_at = now();

            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['username' => 'Ese nombre de usuario ya está en uso.']);
            }

            Role::query()->firstOrCreate([
                'name' => 'user',
                'guard_name' => 'web',
            ]);

            $user->syncRoles(['user']);

            $user->profile()->create();

            return [$user, $user->issueRecoveryCode()];
        });
    }
}

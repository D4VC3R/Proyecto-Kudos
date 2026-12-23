<?php

namespace App\Actions\Account;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Da de alta a un usuario con su rol base y su perfil.
 */
class RegisterUserAction
{
    /**
     * Crea el usuario, le asigna el rol 'user' y genera su perfil en una transacción, para que un fallo al crear
     * el perfil no deje usuarios sin él.
     *
     * @param  array<string, mixed>  $data  Datos validados del registro (nombre de usuario y contraseña).
     *
     * @throws ValidationException si otra petición se queda antes con el nombre de usuario.
     */
    public function execute(array $data): User
    {
        return DB::transaction(function () use ($data) {
            // `name` repite el nombre de usuario: la columna es obligatoria y la versión anterior de la API la muestra.
            $user = new User([
                'name' => $data['username'],
                'password' => Hash::make($data['password']),
            ]);
            $user->username = $data['username'];
            // Ya no la usa nadie, pero sin ella la versión anterior de la API y de la web bloquean la cuenta.
            $user->email_verified_at = now();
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

            return $user;
        });
    }
}

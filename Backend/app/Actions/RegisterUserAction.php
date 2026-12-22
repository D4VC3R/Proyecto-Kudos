<?php

namespace App\Actions;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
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
     * el perfil no deje usuarios sin él. El evento Registered se lanza después, con la cuenta ya guardada.
     *
     * @param  array<string, mixed>  $data  Datos validados del registro (nombre de usuario y contraseña).
     *
     * @throws ValidationException si otra petición se queda antes con el nombre de usuario.
     */
    public function execute(array $data): User
    {
        $user = DB::transaction(function () use ($data) {
            // `name` repite el nombre de usuario: la columna es obligatoria y la versión anterior de la API la muestra.
            $user = new User([
                'name' => $data['username'],
                'password' => Hash::make($data['password']),
            ]);
            $user->username = $data['username'];
            // Sin correo no hay nada que confirmar: la cuenta nace verificada para que el middleware 'verified'
            // la deje pasar y el listener de Registered no intente enviar el correo.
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

        event(new Registered($user));

        return $user;
    }
}

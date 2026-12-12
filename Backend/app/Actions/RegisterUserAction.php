<?php

namespace App\Actions;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Da de alta a un usuario con su rol base y su perfil.
 */
class RegisterUserAction
{
    /**
     * Crea el usuario, le asigna el rol 'user' y genera su perfil en una transacción, para que un fallo al crear
     * el perfil no deje usuarios sin él. El evento Registered se lanza después, con la cuenta ya guardada.
     *
     * @param  array<string, mixed>  $data  Datos validados del registro (nombre, correo y contraseña).
     */
    public function execute(array $data): User
    {
        $user = DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);
            // Constancia de la aceptación de la privacidad. No es asignable en masa: solo se escribe aquí.
            $user->privacy_accepted_at = now();
            $user->save();

            Role::query()->firstOrCreate([
                'name' => 'user',
                'guard_name' => 'web',
            ]);

            $user->syncRoles(['user']);

            $user->profile()->create();

            // Con la verificación de email apagada, la cuenta nace verificada: el middleware 'verified'
            // la deja pasar y el listener de Registered no envía el correo (solo lo hace si falta verificar).
            if (! config('auth.verification.enabled')) {
                $user->markEmailAsVerified();
            }

            return $user;
        });

        event(new Registered($user));

        return $user;
    }
}

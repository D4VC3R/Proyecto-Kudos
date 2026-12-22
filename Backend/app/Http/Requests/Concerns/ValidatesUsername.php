<?php

namespace App\Http\Requests\Concerns;

use App\Models\User;
use App\Rules\NotReservedUsername;
use Illuminate\Validation\Rule;

/** Formato del nombre de usuario, compartido por el registro y la edición del perfil. */
trait ValidatesUsername
{
    /** Se llama desde prepareForValidation(): el nombre se valida y se guarda en minúsculas. */
    protected function lowercaseUsername(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => mb_strtolower($this->input('username'))]);
        }
    }

    /**
     * @param  User|null  $owner  Usuario que ya puede tener ese nombre, o null en un alta.
     */
    protected function usernameRules(?User $owner = null): array
    {
        return ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_]+$/D', Rule::unique('users', 'username')->ignore($owner?->id), new NotReservedUsername];
    }

    /**
     * @return array<string, string>
     */
    protected function usernameMessages(): array
    {
        return [
            'username.required' => 'El nombre de usuario es obligatorio.',
            'username.string' => 'El nombre de usuario no es válido.',
            'username.min' => 'El nombre de usuario debe tener al menos 3 caracteres.',
            'username.max' => 'El nombre de usuario no puede superar los 30 caracteres.',
            'username.regex' => 'El nombre de usuario solo puede tener letras minúsculas sin tildes, números y guiones bajos.',
            'username.unique' => 'Ese nombre de usuario ya está en uso.',
        ];
    }
}

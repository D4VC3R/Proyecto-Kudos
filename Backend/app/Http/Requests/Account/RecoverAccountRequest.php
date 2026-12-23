<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Valida la recuperación de una cuenta con su código y limita los intentos por cuenta.
 */
class RecoverAccountRequest extends FormRequest
{
    use ValidatesUsername;

    protected function prepareForValidation(): void
    {
        $this->lowercaseUsername();
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/D'],
            'recovery_code' => ['required', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * Cuenta el intento, también con un nombre que no existe para no delatarlo. Va después de validar: una
     * contraseña demasiado corta no gasta intentos.
     */
    protected function passedValidation(): void
    {
        $key = 'recover:'.$this->validated('username');

        if (RateLimiter::hit($key, 3600) > config('kudos.auth.recoveries_per_hour')) {
            abort(429, 'Demasiados intentos de recuperar esta cuenta. Vuelve a intentarlo dentro de una hora.', [
                'Retry-After' => RateLimiter::availableIn($key),
            ]);
        }
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'El nombre de usuario solo tiene letras sin tildes, números y guiones bajos.',
        ];
    }
}

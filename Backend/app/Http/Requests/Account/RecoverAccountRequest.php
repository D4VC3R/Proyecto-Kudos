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
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/iD'],
            'recovery_code' => ['required', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /** Nombre de usuario como se guarda, en minúsculas. */
    public function username(): string
    {
        return Str::lower($this->validated('username'));
    }

    /**
     * Cuenta el intento, también con un nombre que no existe para no delatarlo. Va después de validar: una
     * contraseña demasiado corta no gasta intentos.
     */
    protected function passedValidation(): void
    {
        $key = 'recover:'.$this->username();

        if (RateLimiter::hit($key, 3600) > config('kudos.auth.recoveries_per_hour')) {
            abort(429, 'Demasiados intentos de recuperar esta cuenta. Vuelve a intentarlo dentro de una hora.', [
                'Retry-After' => RateLimiter::availableIn($key),
            ]);
        }
    }

    public function messages(): array
    {
        return [
            'username.required' => 'El nombre de usuario es obligatorio.',
            'username.string' => 'El nombre de usuario no es válido.',
            'username.max' => 'El nombre de usuario no puede superar los 30 caracteres.',
            'username.regex' => 'El nombre de usuario solo tiene letras sin tildes, números y guiones bajos.',
            'recovery_code.required' => 'El código de recuperación es obligatorio.',
            'recovery_code.string' => 'El código de recuperación no es válido.',
            'recovery_code.max' => 'El código de recuperación no es válido.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }
}

<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gestiona y valida las peticiones de inicio de sesión.
 * Implementa autenticación "stateless" para APIs, validando el hash de la contraseña directamente.
 * También incluye protección contra ataques de fuerza bruta mediante limitación de intentos.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Autentica de forma "Stateless", validando el hash directamente.
     * Devuelve el usuario ya leído para que el controlador no lo vuelva a buscar.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $user = User::where('email', $this->email)->first();

        // Evitamos crear sesiones web (Auth::attempt) porque es una API con Bearer Tokens.
        if (! $user || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $user;
    }

    /**
     * Lanza una excepción HTTP 429 si se supera el límite de intentos.
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));
        $seconds = RateLimiter::availableIn($this->throttleKey());

        abort(429, "Demasiados intentos de inicio de sesión. Inténtalo de nuevo en {$seconds} segundos.", ['Retry-After' => $seconds]);
    }

    /**
     * Genera una clave única para limitar los intentos de inicio de sesión por email e IP.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('email')).'|'.$this->ip());
    }

    /**
     * Mensajes de validación personalizados para las reglas.
     */
    public function messages(): array
    {
        return [
            'email.required' => 'El campo correo electrónico es obligatorio.',
            'email.string' => 'El campo correo electrónico debe ser texto.',
            'email.email' => 'El campo correo electrónico debe ser un correo electrónico válido.',
            'password.required' => 'El campo contraseña es obligatorio.',
            'password.string' => 'El campo contraseña debe ser texto.',
        ];
    }
}

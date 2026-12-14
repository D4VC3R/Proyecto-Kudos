<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gestiona y valida las peticiones de inicio de sesión.
 * Abre la sesión con el guard 'web' (cookie de Sanctum) y limita los intentos contra la fuerza bruta.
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
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Comprueba las credenciales y abre la sesión, con la cookie de "Recordarme" si se pide.
     * A una cuenta suspendida no se le abre la sesión, pero se devuelve igualmente para que el
     * controlador responda con el motivo. El usuario sale ya leído y el controlador no lo vuelve a buscar.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $guard = Auth::guard('web');
        $banned = false;

        // El callback solo se ejecuta con las credenciales correctas: decide si se abre la sesión.
        $loggedIn = $guard->attemptWhen(
            $this->only('email', 'password'),
            function (User $user) use (&$banned) {
                $banned = $user->isCurrentlyBanned();

                return ! $banned;
            },
            $this->boolean('remember'),
        );

        if (! $loggedIn && ! $banned) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $guard->getLastAttempted();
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
            'remember.boolean' => 'El campo recordarme debe ser verdadero o falso.',
        ];
    }
}

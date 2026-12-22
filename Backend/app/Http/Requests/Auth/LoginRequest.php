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
 * `username` admite el nombre de usuario o, si lleva @, el correo de las cuentas que lo tienen.
 * Abre la sesión con el guard 'web' (cookie de Sanctum) y limita los intentos contra la fuerza bruta.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // La web anterior, que puede seguir abierta en una pestaña, manda el correo en `email`.
        if (! $this->has('username')) {
            $this->merge(['username' => $this->input('email')]);
        }
    }

    public function rules(): array
    {
        return [
            'username' => ['bail', 'required', 'string', $this->hasEmail() ? 'email' : 'regex:/^[a-z0-9_]+$/iD'],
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
            [...$this->identifier(), 'password' => $this->input('password')],
            function (User $user) use (&$banned) {
                $banned = $user->isCurrentlyBanned();

                return ! $banned;
            },
            $this->boolean('remember'),
        );

        if (! $loggedIn && ! $banned) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $guard->getLastAttempted();
    }

    /** Lo escrito es un correo, no un nombre de usuario (que no admite la @). */
    private function hasEmail(): bool
    {
        return is_string($this->input('username')) && str_contains($this->input('username'), '@');
    }

    /**
     * Columna y valor con los que se busca la cuenta. Los nombres de usuario se guardan en minúsculas.
     *
     * @return array<string, string>
     */
    private function identifier(): array
    {
        $username = $this->input('username');

        return $this->hasEmail() ? ['email' => $username] : ['username' => Str::lower($username)];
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
     * Genera una clave única para limitar los intentos de inicio de sesión por usuario escrito e IP.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('username')).'|'.$this->ip());
    }

    /**
     * Mensajes de validación personalizados para las reglas.
     */
    public function messages(): array
    {
        return [
            'username.required' => 'El nombre de usuario es obligatorio.',
            'username.string' => 'El nombre de usuario debe ser texto.',
            'username.email' => 'El correo electrónico no es válido.',
            'username.regex' => 'El nombre de usuario solo tiene letras sin tildes, números y guiones bajos.',
            'password.required' => 'El campo contraseña es obligatorio.',
            'password.string' => 'El campo contraseña debe ser texto.',
            'remember.boolean' => 'El campo recordarme debe ser verdadero o falso.',
        ];
    }
}

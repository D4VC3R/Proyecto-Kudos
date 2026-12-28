<?php

namespace App\Http\Requests\Account;

use App\Rules\FileOrUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la edición del perfil. `username` y `email` se guardan en `users`, y cambiarlos exige la contraseña actual,
 * porque sirven para iniciar sesión.
 */
class UpdateProfileRequest extends FormRequest
{
    use ValidatesUsername;

    protected function prepareForValidation(): void
    {
        $this->lowercaseUsername();

        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'avatar' => ['sometimes', 'nullable', new FileOrUrl],
            'biography' => ['nullable', 'string', 'max:500'],
            'social_links' => ['nullable', 'array', 'max:5'],
            'social_links.*' => ['required_with:social_links', 'url', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'birthdate' => ['nullable', 'date', 'before:-14 years', 'after:1900-01-01'],
            // Slugs de categorías activas (onboarding). Lista vacía permitida.
            'interests' => ['sometimes', 'array', 'max:20'],
            'interests.*' => ['required', 'string', 'distinct', Rule::exists('categories', 'slug')->where('is_active', true)],
            // No se exige que estén en el catálogo: la lista de la que se eligen se cachea, y una plataforma que haya salido
            // de él entretanto no debe impedir guardar las demás.
            'watch_provider_ids' => ['sometimes', 'array', 'max:'.config('discovery.filters.max_watch_providers')],
            'watch_provider_ids.*' => ['required', 'integer:strict', 'min:1', 'distinct'],
            // username vive en users; sin la clave no se toca, y no se puede vaciar.
            'username' => ['sometimes', ...$this->usernameRules($this->user())],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'password' => $this->changesLogin() ? ['bail', 'required', 'string', 'current_password:sanctum'] : ['exclude'],
            'is_public' => ['sometimes', 'boolean'],
            'show_dna' => ['sometimes', 'boolean'],
            'soulmates_enabled' => ['sometimes', 'boolean'],
            'wishlist_matches_enabled' => ['sometimes', 'boolean'],
            'ratings_visible_to_connections' => ['sometimes', 'boolean'],
            'push_connections' => ['sometimes', 'boolean'],
            'push_messages' => ['sometimes', 'boolean'],
            'push_releases' => ['sometimes', 'boolean'],
            'push_offer_dismissed' => ['sometimes', 'boolean'],
            'getting_started_dismissed' => ['sometimes', 'boolean'],
            'social_settings_decided' => ['sometimes', 'boolean'],
        ];
    }

    /** La web envía el formulario entero: solo cuenta como cambio un valor distinto del guardado. */
    private function changesLogin(): bool
    {
        return collect(['username', 'email'])
            ->contains(fn (string $field) => $this->exists($field) && $this->input($field) !== $this->user()->{$field});
    }

    public function messages(): array
    {
        return [
            ...$this->usernameMessages(),
            'email.email' => 'El correo electrónico no es válido.',
            'email.unique' => 'Ese correo ya está en uso.',
            'password.required' => 'Escribe tu contraseña para cambiar el nombre de usuario o el correo.',
            'birthdate.before' => 'Debes tener al menos 14 años para registrarte.',
            'interests.*.exists' => 'Alguna de las categorías elegidas no existe o no está disponible.',
            'watch_provider_ids.*' => 'La selección de plataformas no es válida.',
            'is_public.boolean' => 'La visibilidad del perfil no es válida.',
            'show_dna.boolean' => 'La visibilidad de tu ADN no es válida.',
            'soulmates_enabled.boolean' => 'El valor de «Almas gemelas» no es válido.',
            'wishlist_matches_enabled.boolean' => 'El valor de «Qué vemos juntos» no es válido.',
            'ratings_visible_to_connections.boolean' => 'El valor de «Mis conexiones pueden ver mis notas» no es válido.',
            'push_connections.boolean' => 'El valor de los avisos de conexiones no es válido.',
            'push_messages.boolean' => 'El valor de los avisos de mensajes no es válido.',
            'push_releases.boolean' => 'El valor de los avisos de estrenos no es válido.',
        ];
    }
}

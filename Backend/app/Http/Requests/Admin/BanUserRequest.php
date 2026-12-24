<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Gestiona y valida las peticiones de suspensión de usuarios por parte de administradores.
 */
class BanUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'is_permanent' => ['sometimes', 'boolean'],
            'days' => ['required_unless:is_permanent,true', 'nullable', 'integer', 'min:1', 'max:3650'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->user()->is($this->route('user'))) {
                $validator->errors()->add('user', 'No puedes suspender tu propia cuenta.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'days.required_unless' => 'El campo días es obligatorio.',
        ];
    }
}

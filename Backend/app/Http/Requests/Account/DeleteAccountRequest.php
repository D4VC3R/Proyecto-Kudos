<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el borrado de la propia cuenta: exige la contraseña actual.
 */
class DeleteAccountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password:sanctum'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Escribe tu contraseña para confirmar el borrado.',
        ];
    }
}

<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la generación de otro código de recuperación: exige la contraseña actual.
 */
class GenerateRecoveryCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password:sanctum'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Escribe tu contraseña para generar el código.',
            'password.current_password' => 'La contraseña no es correcta.',
        ];
    }
}

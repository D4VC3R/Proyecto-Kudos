<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el cierre de sesión. `push_endpoint` es la suscripción push de ese navegador, si la tiene.
 */
class LogoutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'push_endpoint' => ['nullable', 'string'],
        ];
    }
}

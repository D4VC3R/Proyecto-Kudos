<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la baja de un dispositivo.
 */
class DeletePushSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'endpoint.*' => 'Falta el dispositivo que se quiere dar de baja.',
        ];
    }
}

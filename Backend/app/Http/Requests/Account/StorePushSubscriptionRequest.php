<?php

namespace App\Http\Requests\Account;

use App\Rules\PushEndpoint;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el alta de un dispositivo: el JSON que da `PushSubscription.toJSON()` en el navegador.
 */
class StorePushSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'endpoint' => ['bail', 'required', 'string', 'max:1024', new PushEndpoint],
            'keys' => ['required', 'array'],
            // Una clave pública P-256 sin comprimir (65 bytes) y un secreto de 16, en base64url.
            'keys.p256dh' => ['required', 'string', 'regex:/^B[A-P][A-Za-z0-9_-]{85}$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ];
    }

    public function messages(): array
    {
        return [
            'endpoint.*' => 'El servicio de avisos de este navegador no es válido.',
            'keys.*' => 'Faltan las claves de este navegador.',
            'keys.*.*' => 'Las claves de este navegador no son válidas.',
        ];
    }
}

<?php

namespace App\Http\Requests\Social;

use App\Models\Item;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida un mensaje privado: un texto, un título recomendado (`item_id`) o las dos cosas. `client_id` lo genera el cliente y lo repite al reintentar, para no enviarlo dos veces.
 */
class SendMessageRequest extends FormRequest
{
    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'uuid'],
            // PostgreSQL no admite el carácter nulo ni UTF-8 mal formado, y con ellos el envío acabaría en un 500.
            'body' => ['nullable', 'required_without:item_id', 'string', 'max:1000', 'regex:/\A[^\x00]*\z/u'],
            'item_id' => ['bail', 'nullable', 'uuid', function (string $attribute, string $value, Closure $fail) {
                if (! Item::query()->visible()->whereKey($value)->exists()) {
                    $fail('Este título ya no está disponible.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_id.*' => 'El identificador del mensaje no es válido.',
            'body.required_without' => 'Escribe un mensaje.',
            'body.string' => 'El mensaje debe ser texto.',
            'body.max' => 'El mensaje no puede superar los 1000 caracteres.',
            'body.regex' => 'El mensaje tiene caracteres que no se pueden enviar.',
            'item_id.uuid' => 'El título no es válido.',
        ];
    }
}

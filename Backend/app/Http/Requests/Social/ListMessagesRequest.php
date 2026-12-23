<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida qué mensajes de una conversación se piden: los posteriores a uno, los anteriores o, sin nada, los últimos.
 */
class ListMessagesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'after' => ['sometimes', 'integer', 'min:0', 'max:2147483647', 'prohibits:before'],
            'before' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'after.prohibits' => 'Pide los mensajes anteriores o los posteriores, no las dos cosas.',
            'after.*' => 'La posición no es válida.',
            'before.*' => 'La posición no es válida.',
        ];
    }
}

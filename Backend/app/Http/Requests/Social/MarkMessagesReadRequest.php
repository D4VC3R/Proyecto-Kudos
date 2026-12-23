<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida hasta qué mensaje ha leído el usuario.
 */
class MarkMessagesReadRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'position' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'position.*' => 'Indica hasta qué mensaje has leído.',
        ];
    }
}

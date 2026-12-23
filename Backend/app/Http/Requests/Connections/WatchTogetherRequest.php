<?php

namespace App\Http\Requests\Connections;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la categoría de «Qué vemos juntos».
 */
class WatchTogetherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'nullable', 'string', Rule::exists('categories', 'slug')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'category.exists' => 'La categoría elegida no existe o no está disponible.',
        ];
    }
}

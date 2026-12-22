<?php

namespace App\Http\Requests\Soulmates;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la página y la categoría del listado de «Almas gemelas».
 */
class ListSoulmatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'nullable', 'string', Rule::exists('categories', 'slug')->where('is_active', true)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.exists' => 'La categoría elegida no existe o no está disponible.',
            'page.integer' => 'La página debe ser un número entero.',
            'page.min' => 'La página debe ser 1 o más.',
        ];
    }
}

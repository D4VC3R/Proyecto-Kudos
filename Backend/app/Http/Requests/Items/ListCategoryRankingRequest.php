<?php

namespace App\Http\Requests\Items;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la paginación del ranking público de una categoría.
 * per_page va acotado para que una petición anónima no pueda pedir la categoría entera de una vez.
 */
class ListCategoryRankingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}

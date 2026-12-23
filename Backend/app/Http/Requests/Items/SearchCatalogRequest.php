<?php

namespace App\Http\Requests\Items;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la búsqueda en el catálogo externo desde /buscar.
 */
class SearchCatalogRequest extends FormRequest
{
    use ValidatesCatalogCategory;

    public function rules(): array
    {
        return [
            'category' => $this->catalogCategoryRules(),
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    /**
     * Mensajes de validación personalizados para las reglas.
     */
    public function messages(): array
    {
        return [
            ...$this->catalogCategoryMessages(),
            'q.required' => 'Escribe qué quieres buscar.',
            'q.min' => 'La búsqueda debe tener al menos 2 caracteres.',
            'q.max' => 'La búsqueda no puede superar los 100 caracteres.',
        ];
    }
}

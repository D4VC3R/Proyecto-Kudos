<?php

namespace App\Http\Requests\Items;

use App\Catalog\CatalogProviderRegistry;
use App\Catalog\Providers\RecognizesExternalIds;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la importación bajo demanda de un título del catálogo externo.
 */
class ImportCatalogItemRequest extends FormRequest
{
    use ValidatesCatalogCategory;

    public function rules(): array
    {
        return [
            'category' => $this->catalogCategoryRules(),
            'external_id' => ['required', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail) {
                $category = $this->input('category');

                if (! is_string($category) || ! in_array($category, $this->catalogCategorySlugs(), true) || ! is_string($value)) {
                    return; // ya falla la regla de la categoría o la de string
                }

                $provider = app(CatalogProviderRegistry::class)->forCategory($category);

                if ($provider instanceof RecognizesExternalIds && ! $provider->recognizes($value)) {
                    $fail('Este identificador no corresponde a la categoría elegida.');
                }
            }],
        ];
    }

    /**
     * Mensajes de validación personalizados para las reglas.
     */
    public function messages(): array
    {
        return [
            ...$this->catalogCategoryMessages(),
            'external_id.required' => 'Falta el identificador del título.',
            'external_id.max' => 'El identificador no puede superar los 100 caracteres.',
        ];
    }
}

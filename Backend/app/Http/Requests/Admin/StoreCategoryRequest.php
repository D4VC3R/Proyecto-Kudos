<?php

namespace App\Http\Requests\Admin;

use App\Rules\NotReserved;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Gestiona y valida las peticiones de creación de categorías.
 */
class StoreCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            'description' => ['required', 'string', 'max:1000'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:categories,slug', 'alpha_dash', NotReserved::slug()],
            'image' => ['nullable', 'string', 'url', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Ya existe una categoría con ese nombre.',
            'slug.unique' => 'Ya existe una categoría con ese slug.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Si no se proporciona slug, generarlo automáticamente desde el nombre
        if (! $this->slug && $this->name) {
            $this->merge([
                'slug' => Str::slug($this->name),
            ]);
        }
    }
}

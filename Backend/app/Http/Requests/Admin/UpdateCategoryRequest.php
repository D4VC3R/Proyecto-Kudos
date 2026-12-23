<?php

namespace App\Http\Requests\Admin;

use App\Rules\NotReserved;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Gestiona y valida las peticiones de actualización de categorías.
 */
class UpdateCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        $categoryId = $this->route('category')->id;

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->ignore($categoryId),
            ],
            'description' => ['sometimes', 'required', 'string', 'max:1000'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                NotReserved::slug(),
                Rule::unique('categories', 'slug')->ignore($categoryId),
            ],
            'image' => ['sometimes', 'nullable', 'string', 'url', 'max:500'],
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
        // Si se actualiza el nombre pero no el slug, regenerar el slug
        if ($this->has('name') && ! $this->has('slug')) {
            $this->merge([
                'slug' => Str::slug($this->name),
            ]);
        }
    }
}

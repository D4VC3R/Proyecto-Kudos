<?php

namespace App\Http\Requests\Lists;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la edición de una lista editorial. El slug no cambia al editar el título.
 */
class UpdateEditorialListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_ranked' => ['sometimes', 'boolean'],
            'cover_item_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('items', 'id')->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'cover_item_id.exists' => 'El ítem de portada no existe.',
        ];
    }
}

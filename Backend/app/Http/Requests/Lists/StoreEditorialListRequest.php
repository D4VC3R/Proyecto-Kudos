<?php

namespace App\Http\Requests\Lists;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la creación de una lista editorial.
 * No acepta visibility, is_editorial, slug ni user_id: los fija el controlador.
 */
class StoreEditorialListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_ranked' => ['sometimes', 'boolean'],
            'cover_item_id' => ['nullable', 'uuid', Rule::exists('items', 'id')->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'cover_item_id.exists' => 'El ítem de portada no existe.',
        ];
    }
}

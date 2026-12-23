<?php

namespace App\Http\Requests\Admin;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gestiona y valida las peticiones de actualización de ítems por parte de administradores.
 */
class AdminUpdateItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'min:20', 'max:2000'],
            'category_id' => ['sometimes', 'required', 'uuid', 'exists:categories,id'],
            'status' => ['sometimes', 'string', 'in:'.Item::STATUS_ACTIVE.','.Item::STATUS_INACTIVE],
            'moderation_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}

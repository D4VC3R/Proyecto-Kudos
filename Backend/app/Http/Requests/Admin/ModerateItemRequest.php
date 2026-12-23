<?php

namespace App\Http\Requests\Admin;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gestiona y valida las peticiones de moderación de ítems por parte de administradores.
 */
class ModerateItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:'.Item::STATUS_ACTIVE.','.Item::STATUS_INACTIVE],
            'reason' => ['nullable', 'required_if:status,'.Item::STATUS_INACTIVE, 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required_if' => 'El motivo es obligatorio al desactivar un item.',
        ];
    }
}

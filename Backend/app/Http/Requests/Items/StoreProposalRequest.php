<?php

namespace App\Http\Requests\Items;

use App\Rules\FileOrUrl;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gestiona y valida las peticiones de creación de propuestas por parte de usuarios.
 */
class StoreProposalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:20', 'max:2000'],
            'image_path' => ['nullable', new FileOrUrl],
            'category_id' => ['required', 'uuid', 'exists:categories,id'],
        ];
    }
}

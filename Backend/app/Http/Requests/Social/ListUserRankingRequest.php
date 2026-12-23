<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Gestiona y valida las peticiones de listado de ranking de usuarios por parte de usuarios.
 */
class ListUserRankingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}

<?php

namespace App\Http\Requests\Lists;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el listado de las listas propias del usuario. `item_id` opcional: marca las que ya lo contienen.
 */
class ListOwnListsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'item_id' => ['sometimes', 'uuid'],
        ];
    }
}

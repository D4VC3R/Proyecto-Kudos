<?php

namespace App\Http\Requests\Lists;

use App\Models\Item;
use App\Models\UserList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida que se añada un ítem a una lista, sin repetirlo. En las propias solo valen los ítems activos.
 */
class AddListItemRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var UserList $list */
        $list = $this->route('list');
        $exists = Rule::exists('items', 'id')->whereNull('deleted_at');

        return [
            'item_id' => [
                'required',
                'uuid',
                $list->is_editorial ? $exists : $exists->where('status', Item::STATUS_ACTIVE),
                Rule::unique('list_items', 'item_id')->where('list_id', $list->id),
            ],
            'note' => ['nullable', 'string', 'max:280'],
        ];
    }

    public function messages(): array
    {
        return [
            'item_id.exists' => 'El ítem no existe.',
            'item_id.unique' => 'El ítem ya está en la lista.',
        ];
    }
}

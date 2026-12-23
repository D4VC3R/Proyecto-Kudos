<?php

namespace App\Http\Requests\Lists;

use App\Models\ListItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Valida el reordenado de una lista: hay que enviar todos sus ítems, cada uno una vez.
 */
class ReorderListItemsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $sent = collect($this->input('item_ids', []))->sort()->values()->all();
            $current = ListItem::query()->where('list_id', $this->route('list')->id)->pluck('item_id')->sort()->values()->all();

            if ($sent !== $current) {
                $validator->errors()->add('item_ids', 'Envía todos los ítems de la lista, cada uno una vez.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'item_ids.*.distinct' => 'Hay ítems repetidos en el orden.',
        ];
    }
}

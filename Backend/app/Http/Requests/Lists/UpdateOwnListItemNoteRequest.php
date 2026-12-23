<?php

namespace App\Http\Requests\Lists;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la edición de la nota de una entrada de una lista propia. `null` o vacía la borra.
 */
class UpdateOwnListItemNoteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'note' => ['present', 'nullable', 'string', 'max:280'],
        ];
    }

    public function messages(): array
    {
        return [
            'note.present' => 'La nota es obligatoria (puede ir vacía).',
        ];
    }
}

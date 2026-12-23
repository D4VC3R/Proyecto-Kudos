<?php

namespace App\Http\Requests\Votes;

use App\Models\VoteImportRow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el listado de las filas de una importación propia, por estado.
 */
class ListVoteImportRowsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(VoteImportRow::STATUSES)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.*' => 'Indica un estado de fila válido.',
            'page.*' => 'La página debe ser un número entero mayor que 0.',
            'per_page.*' => 'Puedes pedir entre 1 y 50 filas por página.',
        ];
    }
}

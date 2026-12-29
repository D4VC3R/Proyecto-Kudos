<?php

namespace App\Http\Requests\Votes;

use App\Models\VoteImportRow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el listado de las filas de una importación propia. Los estados llegan separados por comas
 * (?status=found,discarded).
 */
class ListVoteImportRowsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('status'))) {
            $this->merge(['status' => explode(',', $this->input('status'))]);
        }
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'array'],
            'status.*' => [Rule::in(VoteImportRow::STATUSES)],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.*' => 'Indica un estado de fila válido.',
            'status.*.*' => 'Indica un estado de fila válido.',
            'category.*' => 'La categoría no es válida.',
            'search.*' => 'La búsqueda no puede superar los 255 caracteres.',
            'page.*' => 'La página debe ser un número entero mayor que 0.',
            'per_page.*' => 'Puedes pedir entre 1 y 50 filas por página.',
        ];
    }
}

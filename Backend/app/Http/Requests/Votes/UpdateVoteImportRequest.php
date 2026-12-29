<?php

namespace App\Http\Requests\Votes;

use App\Models\VoteImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Valida los cambios antes de confirmar: la escala de un archivo genérico, la candidata elegida en las filas dudosas
 * (`candidate` es su posición en `candidates`; null, ninguna de ellas) y las encontradas que se marcan o desmarcan: las de
 * `selection.rows` o, sin él, todas las que cumplen los filtros de GET /rows.
 */
class UpdateVoteImportRequest extends FormRequest
{
    /** Lo que cabe en `position`: un número mayor daría un error de la base de datos. */
    private const ROW = 'between:1,32767';

    public function rules(): array
    {
        return [
            'scale' => ['required_without_all:choices,selection', 'integer', Rule::in(VoteImport::SCALES)],
            'choices' => ['required_without_all:scale,selection', 'array', 'min:1', 'max:100'],
            'choices.*.row' => ['required', 'integer', self::ROW, 'distinct'],
            'choices.*.candidate' => ['present', 'nullable', 'integer', 'min:0'],
            'selection' => ['sometimes', 'array', 'min:1'],
            'selection.selected' => ['required_with:selection', 'boolean'],
            'selection.rows' => ['sometimes', 'array', 'min:1', 'max:100'],
            'selection.rows.*' => ['integer', self::ROW],
            'selection.category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'selection.search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'scale.required_without_all' => 'Indica la escala o los títulos elegidos.',
            'scale.*' => 'La escala tiene que ser 5, 10 o 100.',
            'choices.required_without_all' => 'Indica la escala o los títulos elegidos.',
            'choices.max' => 'Puedes guardar hasta 100 títulos a la vez.',
            'choices.*' => 'Los títulos elegidos no son válidos.',
            'choices.*.*' => 'Los títulos elegidos no son válidos.',
            'selection.*' => 'La selección no es válida.',
            'selection.*.*' => 'La selección no es válida.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $import = $this->route('voteImport');

            if ($validator->errors()->isNotEmpty() || ! $this->has('scale')) {
                return;
            }

            if ($import->source !== VoteImport::SOURCE_GENERIC) {
                $validator->errors()->add('scale', 'La escala de este servicio no se puede cambiar.');
            } elseif ($this->integer('scale') < $import->max_rating) {
                $validator->errors()->add('scale', 'El archivo tiene notas más altas que esa escala.');
            }
        });
    }
}

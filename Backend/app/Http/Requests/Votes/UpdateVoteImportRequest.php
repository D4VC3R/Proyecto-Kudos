<?php

namespace App\Http\Requests\Votes;

use App\Models\VoteImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Valida los cambios antes de confirmar: la escala de un archivo genérico y la candidata elegida en las filas dudosas
 * (`candidate` es su posición en `candidates`; null, ninguna de ellas).
 */
class UpdateVoteImportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scale' => ['required_without:choices', 'integer', Rule::in(VoteImport::SCALES)],
            'choices' => ['required_without:scale', 'array', 'min:1', 'max:100'],
            'choices.*.row' => ['required', 'integer', 'distinct'],
            'choices.*.candidate' => ['present', 'nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'scale.required_without' => 'Indica la escala o los títulos elegidos.',
            'scale.*' => 'La escala tiene que ser 5, 10 o 100.',
            'choices.required_without' => 'Indica la escala o los títulos elegidos.',
            'choices.max' => 'Puedes guardar hasta 100 títulos a la vez.',
            'choices.*' => 'Los títulos elegidos no son válidos.',
            'choices.*.*' => 'Los títulos elegidos no son válidos.',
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

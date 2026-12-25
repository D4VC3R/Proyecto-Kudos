<?php

namespace App\Http\Requests\Votes;

use App\Models\Item;
use App\Models\Vote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Gestiona y valida las peticiones de actualización de votos por parte de usuarios.
 */
class UpdateVoteRequest extends FormRequest
{
    /**
     * Si no se envía el tipo destino, es el actual del voto.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['type' => $this->input('type') ?? $this->route('vote')->type]);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Vote::TYPE_VOTE, Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED])],
            'rating' => [
                'nullable',
                'integer',
                'min:0',
                'max:100',
                // Pasar a valoración desde want/not_interested exige nota; cambiar la nota de un vote la deja opcional
                Rule::requiredIf(fn () => $this->input('type') === Vote::TYPE_VOTE && $this->route('vote')->type !== Vote::TYPE_VOTE),
                Rule::prohibitedIf(fn () => in_array($this->input('type'), [Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED], true)),
            ],
        ];
    }

    /**
     * Rechaza el cambio si el ítem ya no está disponible o está inactivo, y si se intenta convertir una valoración en
     * want/not_interested (hay que borrarla y crear el voto de nuevo).
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $vote = $this->route('vote');

            // Un ítem borrado (soft delete) no admite cambios, igual que al emitir
            if (! $vote->item) {
                $validator->errors()->add('vote', 'No se puede actualizar el voto porque el ítem ya no está disponible.');
            } elseif ($vote->item->status !== Item::STATUS_ACTIVE) {
                $validator->errors()->add('vote', 'No se puede actualizar el voto porque el item está inactivo.');
            }

            if ($vote->type === Vote::TYPE_VOTE && $this->input('type') !== Vote::TYPE_VOTE) {
                $validator->errors()->add('vote', 'Una valoración no se puede convertir en "me interesa" ni en "no me interesa": bórrala y vuelve a crearla.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Para valorar el ítem hace falta una puntuación.',
            'rating.prohibited' => 'Solo se puntúa al valorar: "me interesa" y "no me interesa" no llevan puntuación.',
        ];
    }
}

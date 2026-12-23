<?php

namespace App\Http\Requests\Votes;

use App\Models\Vote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Gestiona y valida las peticiones de listado de votos del usuario autenticado.
 */
class ListMyVotesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in([Vote::TYPE_VOTE, Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED, Vote::TYPE_SKIP])],
            'category_slug' => ['sometimes', 'nullable', 'string', 'exists:categories,slug'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            // La fecha la pone el cliente: "hoy" depende de su zona horaria, y la API va en UTC
            'available_on' => ['sometimes', 'date_format:Y-m-d'],
            'exclude_item_id' => ['sometimes', 'uuid'],
            'random' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Mensajes de validación personalizados para las reglas.
     */
    public function messages(): array
    {
        return [
            'available_on.date_format' => 'La fecha de disponibilidad debe tener el formato AAAA-MM-DD.',
            'exclude_item_id.uuid' => 'El ítem que se excluye no es válido.',
        ];
    }
}

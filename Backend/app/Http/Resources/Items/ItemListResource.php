<?php

namespace App\Http\Resources\Items;

use App\Models\Item;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para representar un ítem en listados.
 * Incluye información básica del ítem, su categoría, estado de votación del usuario, y permisos de edición/eliminación.
 * Se utiliza para mostrar ítems en vistas de listado, proporcionando la información esencial y acciones disponibles según el rol del usuario.
 * Incluye original_title, released_at, los atributos de tarjeta (show_in_card) y las variantes thumb y banner de la primera imagen.
 */
class ItemListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Item $item */
        $item = $this->resource;
        $user = $request->user();

        return [
            'id' => $item->id,
            'name' => $item->name,
            'description' => $item->description,
            'images' => collect($item->images ?? [])
                ->take(1)
                ->map(fn ($img) => [
                    // Las dos variantes, para que el frontend elija con srcset según el ancho y la densidad.
                    'variants' => [
                        'thumb' => $img['variants']['thumb'] ?? null,
                        'banner' => $img['variants']['banner'] ?? null,
                    ],
                    'meta' => $img['meta'] ?? null,
                    'alt' => $img['alt'] ?? null,
                ])->toArray(),
            'status' => $item->status,
            'vote_avg' => (float) $item->vote_avg,
            /** @var float|null */
            'rating_avg' => $item->rating_avg,
            'vote_count' => (int) $item->vote_count,
            'original_title' => $item->original_title,
            'released_at' => $item->released_at?->toDateString(),
            'attributes' => (object) $this->cardAttributes($item),
            'user_vote' => $this->when(
                $user && $item->relationLoaded('userVote') && $item->userVote,
                fn () => [
                    'id' => $item->userVote->id,
                    'type' => $item->userVote->type,
                    /** @var float|null */
                    'score' => $item->userVote->score,
                    'rating' => $item->userVote->rating,
                    'voted_at' => $item->userVote->created_at?->toIso8601String(),
                ]
            ),

            'can_vote' => $this->resolveCanVote($user, $item),
            'can_edit' => $this->when($user instanceof User, fn () => $user->can('update', $item)),
            'can_delete' => $this->when($user instanceof User, fn () => $user->can('delete', $item)),

            'category' => new CategoryResource($this->whenLoaded('category')),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $item->creator->id,
                'name' => $item->creator->username,
            ]),
        ];
    }

    protected function resolveCanVote(?User $user, Item $item): bool
    {
        if (! $user || $item->status !== Item::STATUS_ACTIVE) {
            return false;
        }

        if ($item->relationLoaded('userVote')) {
            return $item->userVote === null;
        }

        return false;
    }

    /**
     * Atributos que muestra la tarjeta: solo las claves con show_in_card del attribute_schema de la categoría,
     * en el orden del esquema. Si la categoría no está cargada o no tiene esquema, ninguno.
     * Se lee con getAttribute() porque $item->attributes es la propiedad interna de Eloquent.
     */
    protected function cardAttributes(Item $item): array
    {
        $attributes = $item->getAttribute('attributes');
        $schema = $item->relationLoaded('category') ? $item->category?->attribute_schema : null;

        if (! is_array($attributes) || $attributes === [] || ! is_array($schema)) {
            return [];
        }

        $card = [];
        foreach ($schema as $field) {
            $key = is_array($field) ? ($field['key'] ?? null) : null;
            if ($key !== null && ! empty($field['show_in_card']) && array_key_exists($key, $attributes)) {
                $card[$key] = $attributes[$key];
            }
        }

        return $card;
    }
}

<?php

namespace App\Http\Resources\Items;

use App\Http\Resources\Items\Concerns\FormatsImages;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ítem en un listado: con la primera imagen y los atributos de tarjeta (show_in_card).
 */
class ItemListResource extends JsonResource
{
    use FormatsImages;

    public function toArray(Request $request): array
    {
        /** @var Item $item */
        $item = $this->resource;

        return [
            'id' => $item->id,
            'name' => $item->name,
            'description' => $item->description,
            'images' => collect($item->images ?? [])
                ->take(1)
                ->map(fn ($image) => $this->imageFields($image))
                ->toArray(),
            // La ficha pinta primero el ítem de la tarjeta: con esto guarda el sitio de la galería, que llega después.
            'has_gallery' => ! empty($item->gallery),
            'status' => $item->status,
            /** @var float|null */
            'rating_avg' => $item->rating_avg,
            'vote_count' => (int) $item->vote_count,
            'original_title' => $item->original_title,
            'released_at' => $item->released_at?->toDateString(),
            'attributes' => (object) $this->cardAttributes($item),
            'user_vote' => $this->when(
                $item->relationLoaded('userVote') && $item->userVote,
                fn () => [
                    'id' => $item->userVote->id,
                    'type' => $item->userVote->type,
                    'rating' => $item->userVote->rating,
                    'voted_at' => $item->userVote->created_at?->toIso8601String(),
                ]
            ),
            // Solo en GET /api/items?search=: por quién sale el ítem.
            'searched_person' => $this->whenLoaded('searchedCredit', fn () => [
                'name' => $item->searchedCredit->person->name,
                /** @var 'director'|'creator'|'cast' */
                'role' => $item->searchedCredit->role,
            ]),

            'category' => new CategoryResource($this->whenLoaded('category')),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $item->creator->id,
                'name' => $item->creator->username,
            ]),
        ];
    }

    /**
     * Atributos que muestra la tarjeta: solo las claves con show_in_card del attribute_schema de la categoría,
     * en el orden del esquema. Si la categoría no está cargada o no tiene esquema, ninguno.
     * Se lee con getAttribute() porque $item->attributes es la propiedad interna de Eloquent.
     */
    private function cardAttributes(Item $item): array
    {
        $attributes = $item->getAttribute('attributes');
        $schema = $item->relationLoaded('category') ? $item->category->attribute_schema : null;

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

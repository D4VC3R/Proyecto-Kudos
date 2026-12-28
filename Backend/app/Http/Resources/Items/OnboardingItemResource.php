<?php

namespace App\Http\Resources\Items;

use App\Models\Item;
use Illuminate\Http\Request;

/**
 * Ítem de la votación inicial: el del listado y las demás imágenes, que ayudan a reconocerlo sin abrir su ficha.
 */
class OnboardingItemResource extends ItemListResource
{
    public function toArray(Request $request): array
    {
        /** @var Item $item */
        $item = $this->resource;

        return [
            ...parent::toArray($request),
            /** @var list<array{thumb: string, large: string}> */
            'gallery' => $item->gallery ?? [],
        ];
    }
}

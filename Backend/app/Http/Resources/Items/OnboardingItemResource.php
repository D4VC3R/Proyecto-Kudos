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
            // Sin las de los destinos: son de Commons y esta pantalla no enseña el crédito que exige su licencia.
            /** @var list<array{thumb: string, large: string}> */
            'gallery' => array_values(array_filter($item->gallery ?? [], fn (array $image) => ! isset($image['license']))),
        ];
    }
}

<?php

namespace App\Http\Resources\Items;

use App\Models\Item;
use App\Models\User;
use App\Services\Items\ItemAttribution;
use App\Services\Items\ItemStatsService;
use App\Services\Social\ConnectionService;
use App\Services\Social\UserBlockService;
use Illuminate\Http\Request;

/**
 * Ficha de un ítem: lo del listado, con todos los atributos y todas las imágenes, y lo que solo enseña la ficha.
 */
class ItemDetailResource extends ItemListResource
{
    public function toArray(Request $request): array
    {
        /** @var Item $item */
        $item = $this->resource;
        $user = $request->user();

        return [
            ...parent::toArray($request),
            'attributes' => (object) ($item->getAttribute('attributes') ?? []),
            'slug' => $item->slug,
            'images' => collect($item->images ?? [])
                ->map(fn ($image) => [
                    ...$this->imageFields($image),
                    'order' => $image['order'] ?? 0,
                    // Crédito de la foto: en Commons, licencia y autor del archivo; en TMDB e IGDB, "© titular de derechos" sin autor.
                    'license' => $image['license'] ?? null,
                    'license_url' => ItemAttribution::imageLicenseUrl($image['license'] ?? null),
                    'author' => $image['author'] ?? null,
                    'source_url' => $image['source_url'] ?? null,
                ])->toArray(),
            /** @var list<array{thumb: string, large: string}> */
            'gallery' => $item->gallery ?? [],
            /** @var array{youtube_id: string, name: string|null, language: string|null}|null */
            'trailer' => $item->trailer,
            'people' => ItemCreditResource::collection($this->whenLoaded('credits')),
            'rating_distribution' => app(ItemStatsService::class)->ratingDistribution($item->id),
            'attribution' => [
                'data_source' => ItemAttribution::dataSource($item),
                'description_source' => ItemAttribution::descriptionSource($item),
            ],

            // «Recomiéndaselo» solo sale si hay a quién. Va con la ficha para que el botón no aparezca después y la mueva.
            'can_recommend' => $this->when(
                $user instanceof User,
                fn () => $item->status === Item::STATUS_ACTIVE && app(ConnectionService::class)->connectedTo($user)->exists(),
            ),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $item->creator->id,
                'name' => $item->creator->username,
                // Solo con perfil público y sin un bloqueo con quien mira: es lo que permite enlazarlo.
                'username' => app(UserBlockService::class)->isBlocked($user, $item->creator) ? null : $item->creator->publicUsername(),
            ]),
        ];
    }
}

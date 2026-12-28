<?php

namespace App\Http\Resources\Social;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Curiosidad de un usuario (UserCuriositiesService::all()).
 */
class UserCuriosityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            /** @var string */
            'key' => $this->resource['key'],
            /** @var int|float */
            'value' => $this->resource['value'],
            /** @var string */
            'unit' => $this->resource['unit'],
            /** @var array{id: string, name: string, slug: string, icon: string|null}|null */
            'category' => $this->resource['category']?->only(['id', 'name', 'slug', 'icon']),
            'user' => new PersonResource($this->resource['user']),
        ];
    }
}

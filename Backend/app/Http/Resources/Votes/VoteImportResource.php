<?php

namespace App\Http\Resources\Votes;

use App\Models\VoteImport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Importación de valoraciones, con su progreso (counts.pending) y su resumen.
 *
 * @mixin VoteImport
 */
class VoteImportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'status' => $this->status,
            'scale' => $this->scale,
            'max_rating' => $this->max_rating,
            'can_change_scale' => $this->source === VoteImport::SOURCE_GENERIC,
            /** @var array{total: int, episodes: int, invalid: int, pending: int, found: int, discarded: int, doubtful: int, not_found: int, already_rated: int, imported: int, not_imported: int} */
            'counts' => $this->counts(),
            // Títulos encontrados que no están en Kudos: por encima del máximo no se importan.
            'new_items' => $this->newItemsCount(),
            'max_new_items' => (int) config('kudos.imports.max_new_items'),
            'created_items' => $this->created_items,
            'created_at' => $this->created_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources\Votes;

use App\Models\VoteImportRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fila de una importación. `row` es su número en el archivo y la identifica al elegir una candidata.
 *
 * @mixin VoteImportRow
 */
class VoteImportRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'row' => $this->position,
            'title' => $this->title,
            'year' => $this->year,
            'category' => $this->category,
            // En la escala del archivo; null en los títulos pendientes, que entran en la wishlist
            'rating' => $this->rating,
            'status' => $this->status,
            'item_id' => $this->item_id,
            /**
             * `thumb` es una ruta de Kudos o la URL completa de la fuente externa.
             *
             * @var list<array{category: string, external_id: string|null, item_id: string|null, name: string, year: int|null, thumb: string|null}>
             */
            'candidates' => $this->candidates ?? [],
        ];
    }
}

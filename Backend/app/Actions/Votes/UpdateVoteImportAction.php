<?php

namespace App\Actions\Votes;

use App\Models\Item;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use App\Services\Votes\VoteImportMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia la escala de una importación sin confirmar, guarda las candidatas elegidas en sus filas dudosas o marca y
 * desmarca las encontradas. Todo se puede volver a cambiar hasta que se confirma.
 */
class UpdateVoteImportAction
{
    /**
     * @param  array{scale?: int, choices?: list<array{row: int, candidate: ?int}>, selection?: array{selected: bool, rows?: list<int>, category?: ?string, search?: ?string}}  $data
     */
    public function execute(VoteImport $import, array $data): VoteImport
    {
        return DB::transaction(function () use ($import, $data) {
            // Bloquea la importación: confirmarla a la vez no puede dejar una elección a medias.
            $import = VoteImport::query()->lockForUpdate()->findOrFail($import->id);

            if (! in_array($import->status, VoteImport::UNCONFIRMED_STATUSES, true)) {
                abort(409, 'Esta importación ya no se puede cambiar.');
            }

            if (isset($data['scale'])) {
                $import->update(['scale' => $data['scale']]);
            }

            $this->choose($import, $data['choices'] ?? []);

            if (isset($data['selection'])) {
                $this->select($import, $data['selection']);
            }

            return $import;
        });
    }

    /**
     * @param  list<array{row: int, candidate: ?int}>  $choices
     */
    private function choose(VoteImport $import, array $choices): void
    {
        $rows = $import->rows()->whereIn('position', array_column($choices, 'row'))->whereNotNull('candidates')->get()->keyBy('position');
        $chosen = [];

        foreach ($choices as $choice) {
            $candidates = $rows->get($choice['row'])?->candidates;

            if ($candidates === null || ($choice['candidate'] !== null && ! isset($candidates[$choice['candidate']]))) {
                throw ValidationException::withMessages(['choices' => 'Alguno de los títulos elegidos no es válido.']);
            }

            $chosen[$choice['row']] = $choice['candidate'] === null ? null : $candidates[$choice['candidate']];
        }

        // La búsqueda puede ser de hace días: el ítem puede haberse retirado o estar ya valorado.
        $items = Item::query()->visible()
            ->whereKey(array_filter(array_column($chosen, 'item_id')))
            ->withExists(['votes as is_rated' => fn ($votes) => $votes->where('user_id', $import->user_id)->whereIn('type', Vote::RATED_TYPES)])
            ->get()->keyBy('id');

        foreach ($chosen as $position => $candidate) {
            $item = $items->get($candidate['item_id'] ?? '');
            $gone = $candidate === null || ($candidate['item_id'] !== null && $item === null);

            $rows[$position]->update($gone
                ? ['status' => VoteImportRow::STATUS_NOT_FOUND, 'item_id' => null, 'external_id' => null, 'match' => null]
                : VoteImportMatcher::attributesFor($candidate, (bool) $item?->is_rated));
        }
    }

    /**
     * @param  array{selected: bool, rows?: list<int>, category?: ?string, search?: ?string}  $selection
     */
    private function select(VoteImport $import, array $selection): void
    {
        $import->rows()
            ->whereIn('status', VoteImportRow::SELECTABLE_STATUSES)
            ->when(isset($selection['rows']), fn ($rows) => $rows->whereIn('position', $selection['rows']))
            ->filter($selection['category'] ?? null, $selection['search'] ?? null)
            ->update(['status' => $selection['selected'] ? VoteImportRow::STATUS_FOUND : VoteImportRow::STATUS_DISCARDED]);
    }
}

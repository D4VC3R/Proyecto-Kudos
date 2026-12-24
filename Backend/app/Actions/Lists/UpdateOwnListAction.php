<?php

namespace App\Actions\Lists;

use App\Models\UserList;
use App\Services\Account\KudosService;
use Illuminate\Support\Facades\DB;

/**
 * Edita una lista propia y da los kudos de publicarla si pasa a ser pública con títulos suficientes.
 */
class UpdateOwnListAction
{
    public function __construct(private readonly KudosService $kudosService) {}

    /**
     * @param  array  $data  Los datos validados.
     * @return list<array{reason: string, label: string, kudos_amount: int}> Las recompensas dadas al dueño.
     */
    public function execute(UserList $list, array $data): array
    {
        return DB::transaction(function () use ($list, $data) {
            // Un ítem añadido a la vez cambia el recuento del que depende la recompensa.
            $list = UserList::query()->lockForUpdate()->findOrFail($list->id);
            $list->update($data);

            $justPublished = $list->wasChanged('visibility') && $list->visibility === UserList::VISIBILITY_PUBLIC;

            return $justPublished && $list->items_count >= config('kudos.rewards.list_published.min_items')
                ? $this->kudosService->processListPublished($list)
                : [];
        });
    }
}

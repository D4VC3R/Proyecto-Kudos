<?php

namespace App\Services\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Social\ConnectionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Movimientos de kudos de una persona, solo para ella.
 */
class KudosHistoryService
{
    public function __construct(private readonly ConnectionService $connectionService) {}

    /**
     * Cada movimiento trae en `subject` lo que lo dio, si quien mira todavía puede verlo: un título visible, una lista
     * suya, la persona con la que sigue conectada o la categoría. Si no, null, sin decir por qué. Que una lista tenga
     * un «me gusta» tampoco dice de quién.
     */
    public function paginateFor(User $user): LengthAwarePaginator
    {
        $page = $user->kudosTransactions()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(config('kudos.movements_per_page'));

        $references = $page->getCollection()->groupBy('reference_type')->map->pluck('reference_id');
        $ids = fn (string $type) => $references->get($type, collect());

        $subjects = collect([
            'item' => Item::visible()->with('category')->whereKey($ids('item'))->get()->keyBy('id'),
            'list' => $user->lists()->whereKey($ids('list'))->get()->keyBy('id'),
            // La propia persona es la referencia de lo que no tiene otra, y no está entre sus conexiones.
            'user' => $this->connectionService->connectedTo($user)->with(User::PUBLIC_CARD)->whereKey($ids('user'))->get()->keyBy('id'),
            'category' => Category::whereKey($ids('category'))->get()->keyBy('id'),
            'proposal' => Proposal::with(['item' => fn ($item) => $item->visible()->with('category')])->whereKey($ids('proposal'))->get()->pluck('item', 'id'),
        ]);

        $page->getCollection()->each(fn (KudosTransaction $transaction) => $transaction->setRelation(
            'subject',
            $subjects->get($transaction->reference_type)?->get($transaction->reference_id),
        ));

        return $page;
    }
}

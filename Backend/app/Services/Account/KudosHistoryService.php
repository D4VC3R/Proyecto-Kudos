<?php

namespace App\Services\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserList;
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
            Item::class => Item::visible()->with('category')->whereKey($ids(Item::class))->get()->keyBy('id'),
            UserList::class => $user->lists()->whereKey($ids(UserList::class))->get()->keyBy('id'),
            // La propia persona es la referencia de lo que no tiene otra, y no está entre sus conexiones.
            User::class => $this->connectionService->connectedTo($user)->with(User::PUBLIC_CARD)->whereKey($ids(User::class))->get()->keyBy('id'),
            Category::class => Category::whereKey($ids(Category::class))->get()->keyBy('id'),
            Proposal::class => Proposal::with(['item' => fn ($item) => $item->visible()->with('category')])->whereKey($ids(Proposal::class))->get()->pluck('item', 'id'),
        ]);

        $page->getCollection()->each(fn (KudosTransaction $transaction) => $transaction->setRelation(
            'subject',
            $subjects->get($transaction->reference_type)?->get($transaction->reference_id),
        ));

        return $page;
    }
}

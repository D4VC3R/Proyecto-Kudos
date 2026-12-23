<?php

namespace App\Services\Items;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\ConnectionService;
use App\Services\Social\UserBlockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Qué opinan los tuyos»: la nota media de las personas afines, anónima, y la de cada conexión que lo permite, con su
 * nombre. No se guarda en caché: romper la conexión, bloquear o apagar el ajuste oculta la nota al momento.
 */
class CircleRatingsService
{
    public function __construct(
        private readonly ConnectionService $connections,
        private readonly UserBlockService $blocks,
    ) {}

    /**
     * @return array{affinity_rating: int|null, connections: Collection<int, Vote>}
     */
    public function for(User $user, Item $item): array
    {
        $connections = $this->connectionVotes($user, $item);

        return [
            'affinity_rating' => $this->affinityRating($user, $item, $connections->pluck('user_id')),
            'connections' => $connections,
        ];
    }

    /**
     * @return Collection<int, Vote> de la nota más alta a la más baja.
     */
    private function connectionVotes(User $user, Item $item): Collection
    {
        $sharing = $this->connections->connectedTo($user)
            ->whereHas('profile', fn (Builder $profile) => $profile->where('ratings_visible_to_connections', true));

        return Vote::query()
            ->where('item_id', $item->id)
            ->where('type', Vote::TYPE_VOTE)
            ->whereIn('user_id', $sharing->select('users.id'))
            ->with('user.profile:id,user_id,avatar,is_public')
            ->orderByDesc('score')
            ->orderBy('id')
            ->get();
    }

    /**
     * Media de 0 a 100, redondeada a múltiplos de affinity.circle.round_to, o null si no llegan a
     * affinity.circle.min_people. No cuenta a quien ya sale con su nombre: con su nota se podría despejar la de las demás.
     *
     * @param  Collection<int, string>  $namedIds
     */
    private function affinityRating(User $user, Item $item, Collection $namedIds): ?int
    {
        $average = DB::table('user_affinities')
            ->join('votes', 'votes.user_id', '=', 'user_affinities.affine_user_id')
            ->where('user_affinities.user_id', $user->id)
            ->whereIn('user_affinities.affine_user_id', User::query()->notCurrentlyBanned()->select('id'))
            ->whereNotIn('user_affinities.affine_user_id', $this->blocks->blockedIds($user))
            ->whereNotIn('user_affinities.affine_user_id', $namedIds)
            ->where('votes.item_id', $item->id)
            ->where('votes.type', Vote::TYPE_VOTE)
            ->havingRaw('COUNT(*) >= ?', [config('affinity.circle.min_people')])
            ->selectRaw('AVG(votes.score) AS average')
            ->value('average');

        $step = config('affinity.circle.round_to');

        return $average === null ? null : (int) round($average * 10 / $step) * $step;
    }
}

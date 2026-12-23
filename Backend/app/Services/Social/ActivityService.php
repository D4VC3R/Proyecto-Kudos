<?php

namespace App\Services\Social;

use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;

/**
 * Lo que hacen las personas que sigue un usuario: valoraciones, reseñas y listas públicas nuevas. Se calcula al leerlo, con
 * las mismas reglas que el perfil público (PublicProfileService): lo que allí deja de verse, aquí también.
 */
class ActivityService
{
    public const TYPE_RATING = 'rating';

    public const TYPE_REVIEW = 'review';

    public const TYPE_LIST = 'list';

    public function __construct(private readonly FollowService $followService) {}

    /**
     * Página de actividad, de la más reciente a la más antigua. Cada entrada trae `type`, `happened_at`, `user` y, en
     * `subject`, el voto, la reseña o la lista.
     */
    public function paginateFor(User $viewer): CursorPaginator
    {
        $followedIds = $this->followService->visibleTo($viewer)
            ->whereIn('users.id', DB::table('follows')->where('follower_id', $viewer->id)->select('followed_id'))
            ->select('users.id');

        // La fecha es la del último cambio: un título que pasa de la wishlist a valorado conserva su created_at.
        $ratings = Vote::query()
            ->selectRaw("id, user_id, updated_at AS happened_at, '".self::TYPE_RATING."' AS type")
            ->whereIn('user_id', $followedIds)
            ->where('type', Vote::TYPE_VOTE)
            ->whereNull('imported_at')
            ->whereHas('item', fn ($item) => $item->visible());

        $reviews = ItemComment::query()
            ->selectRaw("id, user_id, created_at AS happened_at, '".self::TYPE_REVIEW."' AS type")
            ->whereIn('user_id', $followedIds)
            ->whereNotNull('vote_id')
            ->whereNull('parent_id')
            ->where('is_hidden', false)
            ->whereHas('item', fn ($item) => $item->visible());

        $lists = UserList::query()
            ->selectRaw("id, user_id, COALESCE(published_at, created_at) AS happened_at, '".self::TYPE_LIST."' AS type")
            ->whereIn('user_id', $followedIds)
            ->where('is_editorial', false)
            ->publiclyVisible();

        $page = DB::query()
            ->fromSub($ratings->toBase()->unionAll($reviews->toBase())->unionAll($lists->toBase()), 'activity')
            ->orderByDesc('happened_at')
            ->orderByDesc('id')
            ->cursorPaginate(config('kudos.follows.activity_per_page'));

        return $this->loadSubjects($page, $viewer);
    }

    /**
     * Carga de una vez a las personas y lo que ha hecho cada una.
     */
    private function loadSubjects(CursorPaginator $page, User $viewer): CursorPaginator
    {
        $entries = $page->getCollection();
        $ids = fn (string $type) => $entries->where('type', $type)->pluck('id');
        $withItem = fn ($item) => $item->with([
            'category',
            'userVote' => fn ($vote) => $vote->where('user_id', $viewer->id),
        ]);

        $subjects = collect()
            ->concat(Vote::query()->whereKey($ids(self::TYPE_RATING))->with(['item' => $withItem])->get())
            ->concat(ItemComment::query()->whereKey($ids(self::TYPE_REVIEW))->with(['vote:id,type,score', 'item' => $withItem])->get())
            ->concat(UserList::query()->whereKey($ids(self::TYPE_LIST))->withPreviewItems()->get())
            ->keyBy('id');
        $users = User::query()->whereKey($entries->pluck('user_id')->unique())->with('profile:id,user_id,avatar,is_public')->get()->keyBy('id');

        foreach ($entries as $entry) {
            $entry->user = $users->get($entry->user_id);
            $entry->subject = $subjects->get($entry->id);
        }

        // Entre las dos consultas se ha podido borrar algo.
        return $page->setCollection($entries->filter(fn ($entry) => $entry->user !== null && $entry->subject !== null)->values());
    }
}

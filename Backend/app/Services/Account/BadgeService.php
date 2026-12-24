<?php

namespace App\Services\Account;

use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\Vote;
use App\Notifications\BadgeEarnedNotification;
use Illuminate\Support\Facades\DB;

/**
 * Insignias (`kudos.badges`): se ganan una vez y no se pierden.
 */
class BadgeService
{
    /**
     * Da, de las insignias indicadas, las que la persona ya merece y no tiene. Cada acción pasa solo las que puede
     * dar, con su cambio ya guardado.
     *
     * @param  list<string>  $badges  Constantes de UserBadge.
     * @return int Cuántas ha ganado.
     */
    public function award(User $user, array $badges, bool $notify = true): int
    {
        $pending = array_diff($badges, $user->badges()->pluck('badge')->all());

        if ($pending === []) {
            return 0;
        }

        return DB::transaction(function () use ($user, $pending, $notify) {
            // En fila y con los datos releídos: dos acciones a la vez que no se vieran entre sí se quedarían las dos
            // a una de la meta. NO KEY UPDATE por lo mismo que en KudosService::serializeRewards().
            $lockedUser = User::query()->lock('for no key update')->findOrFail($user->id);
            $awarded = 0;

            foreach ($this->progress($lockedUser, $pending) as $badge => ['current' => $current, 'goal' => $goal]) {
                // Sin categorías activas, la meta de «Todoterreno» es 0.
                if ($goal === 0 || $current < $goal) {
                    continue;
                }

                if (UserBadge::query()->insertOrIgnore(['user_id' => $user->id, 'badge' => $badge, 'earned_at' => now()]) === 0) {
                    continue;
                }

                $awarded++;

                if ($notify) {
                    $lockedUser->notify(new BadgeEarnedNotification($badge));
                }
            }

            return $awarded;
        });
    }

    /**
     * Todas las insignias, con el progreso de las que faltan. Solo para su dueño.
     *
     * @return list<array{badge: UserBadge, progress: array{current: int, goal: int}|null}>
     */
    public function overview(User $user): array
    {
        $keys = array_keys(config('kudos.badges'));
        $earned = $user->badges()->get()->keyBy('badge');
        $progress = $this->progress($user, array_diff($keys, $earned->keys()->all()));

        return array_map(fn (string $key) => [
            'badge' => $earned[$key] ?? new UserBadge(['badge' => $key]),
            'progress' => $progress[$key] ?? null,
        ], $keys);
    }

    /**
     * @param  array<string>  $badges
     * @return array<string, array{current: int, goal: int}>
     */
    private function progress(User $user, array $badges): array
    {
        $ratings = array_intersect([UserBadge::ALL_ROUNDER, UserBadge::GLOBETROTTER], $badges) === []
            ? []
            : $this->ratingsByCategory($user);
        $progress = [];

        foreach ($badges as $badge) {
            $goal = config("kudos.badges.{$badge}.goal");

            $current = match ($badge) {
                // Lo que pase de la meta en una categoría no compensa lo que falta en otra.
                UserBadge::ALL_ROUNDER => array_sum(array_map(fn (int $count) => min($count, $goal), $ratings)),
                UserBadge::GLOBETROTTER => $ratings[WikidataPlaceProvider::CATEGORY_SLUG] ?? 0,
                UserBadge::FINE_PEN => $user->comments()->whereNotNull('vote_id')->where('is_hidden', false)->count(),
                UserBadge::CURATOR => (int) $user->lists()->where('is_editorial', false)->max('likes_count'),
                UserBadge::TREASURE_HUNTER => $user->creations_accepted,
                // Al valorar un título deja de estar en la wishlist: solo queda el movimiento de kudos.
                UserBadge::PROMISE_KEPT => $user->kudosTransactions()->where('reason', KudosTransaction::REASON_WISHLIST_RATED)->count(),
                // Cuentan aunque ahora no se vean por un bloqueo o por la cuenta de la otra persona.
                UserBadge::SOULMATE => DB::table('connections')->where('user_a_id', $user->id)->orWhere('user_b_id', $user->id)->count(),
                UserBadge::CONSTANT => $user->max_login_streak_count,
            };

            if ($badge === UserBadge::ALL_ROUNDER) {
                $goal *= count($ratings);
            }

            $progress[$badge] = ['current' => min($current, $goal), 'goal' => $goal];
        }

        return $progress;
    }

    /**
     * @return array<string, int> Valoraciones por slug de cada categoría activa, también las que están a cero.
     */
    private function ratingsByCategory(User $user): array
    {
        $counts = Vote::query()
            ->join('items', 'items.id', '=', 'votes.item_id')
            ->where('votes.user_id', $user->id)
            ->whereIn('votes.type', Vote::RATED_TYPES)
            ->groupBy('items.category_id')
            ->selectRaw('items.category_id, count(*) as ratings')
            ->pluck('ratings', 'category_id');

        return Category::active()->pluck('id', 'slug')->map(fn (string $id) => (int) ($counts[$id] ?? 0))->all();
    }
}

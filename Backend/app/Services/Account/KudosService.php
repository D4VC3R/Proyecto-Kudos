<?php

namespace App\Services\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\Proposal;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\UserList;
use App\Models\Vote;
use App\Notifications\LevelReachedNotification;
use App\Support\KudosLevel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KudosService
{
    public function __construct(private readonly BadgeService $badges) {}

    /**
     * Recompensa por inicio de sesión diario con sistema de rachas.
     *
     * @return array{awarded: bool, streak: int, kudos_awarded: int, base_kudos: int, multiplier: int, server_date: string, is_new_record: bool, is_critical: bool}
     */
    public function processDailyLogin(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $lockedUser = User::lockForUpdate()->findOrFail($user->id);

            $today = CarbonImmutable::now()->startOfDay();
            $todayYmd = $today->toDateString();

            $previousDate = $lockedUser->last_login_streak_date
                ? CarbonImmutable::parse($lockedUser->last_login_streak_date)->startOfDay()
                : null;

            $newStreak = $this->computeStreak($lockedUser->login_streak_count, $previousDate, $today);

            $lockedUser->login_streak_count = $newStreak;

            $isNewRecord = $newStreak > $lockedUser->max_login_streak_count;
            $lockedUser->max_login_streak_count = max($newStreak, $lockedUser->max_login_streak_count);
            $lockedUser->last_login_streak_date = $todayYmd;
            $lockedUser->save();

            $rewardData = $this->getDailyLoginReward($newStreak);
            $kudosAmount = $rewardData['amount'];

            $awarded = $this->award(
                user: $lockedUser,
                amount: $kudosAmount,
                reason: KudosTransaction::REASON_DAILY_LOGIN,
                identifiers: [$lockedUser->id, $todayYmd],
                referenceType: User::class,
                referenceId: $lockedUser->id
            ) !== [];

            $this->badges->award($lockedUser, [UserBadge::CONSTANT]);

            return [
                'awarded' => $awarded,
                'streak' => $newStreak,
                'kudos_awarded' => $awarded ? $kudosAmount : 0,
                'base_kudos' => $rewardData['base'],
                'multiplier' => $rewardData['multiplier'],
                'server_date' => $todayYmd,
                'is_new_record' => $isNewRecord,
                'is_critical' => $rewardData['is_critical'],
            ];
        });
    }

    /**
     * Recompensas por valorar un título por primera vez: la del voto, la de la wishlist, la de estrenar
     * categoría y las de los hitos de valoraciones. Se llama con el voto ya guardado.
     *
     * @return list<array{reason: string, label: string, kudos_amount: int}>
     */
    public function processRating(User $user, string $itemId, bool $fromWishlist): array
    {
        return DB::transaction(function () use ($user, $itemId, $fromWishlist) {
            $this->serializeRewards($user);

            $badges = [UserBadge::ALL_ROUNDER, UserBadge::GLOBETROTTER];
            $rewards = $this->award($user, config('kudos.voting.reward'), KudosTransaction::REASON_VOTE, [$user->id, $itemId], Item::class, $itemId);

            // Solo acompaña a la primera valoración: si no, borrar el voto y pasar por la wishlist volvería a dar kudos.
            if ($fromWishlist && $rewards !== []) {
                $rewards = [...$rewards, ...$this->award($user, config('kudos.rewards.wishlist_rated'), KudosTransaction::REASON_WISHLIST_RATED, [$user->id, $itemId], Item::class, $itemId)];
                $badges[] = UserBadge::PROMISE_KEPT;
            }

            $this->badges->award($user, $badges);

            return [...$rewards, ...$this->awardCategory($user, $itemId), ...$this->awardMilestones($user)];
        });
    }

    /**
     * @return list<array{reason: string, label: string, kudos_amount: int}>
     */
    public function processReview(User $user, string $itemId): array
    {
        $rewards = $this->award($user, config('kudos.rewards.review'), KudosTransaction::REASON_REVIEW, [$user->id, $itemId], Item::class, $itemId);
        $this->badges->award($user, [UserBadge::FINE_PEN]);

        return $rewards;
    }

    public function processFirstImport(User $user): void
    {
        $this->award($user, config('kudos.rewards.first_import'), KudosTransaction::REASON_IMPORT, [$user->id], User::class, $user->id);
    }

    /**
     * @return list<array{reason: string, label: string, kudos_amount: int}>
     */
    public function processProfileCompleted(User $user): array
    {
        return $this->award($user, config('kudos.rewards.profile_completed'), KudosTransaction::REASON_PROFILE, [$user->id], User::class, $user->id);
    }

    /**
     * Las listas premiadas se cuentan por sus movimientos: borrar una lista no deja sitio para otra.
     *
     * @return list<array{reason: string, label: string, kudos_amount: int}>
     */
    public function processListPublished(UserList $list): array
    {
        return DB::transaction(function () use ($list) {
            $user = $list->user;
            $this->serializeRewards($user);

            $reason = KudosTransaction::REASON_LIST_PUBLISHED;
            $rewarded = KudosTransaction::where('user_id', $user->id)->where('reason', $reason)->count();

            if ($rewarded >= config('kudos.rewards.list_published.max_lists')) {
                return [];
            }

            return $this->award($user, config('kudos.rewards.list_published.amount'), $reason, [$list->id], UserList::class, $list->id);
        });
    }

    /** Los kudos son para la persona dueña de la lista. */
    public function processListLiked(User $owner, string $listId, string $likerId): void
    {
        $this->award($owner, config('kudos.rewards.list_liked'), KudosTransaction::REASON_LIST_LIKED, [$listId, $likerId], UserList::class, $listId);
        $this->badges->award($owner, [UserBadge::CURATOR]);
    }

    /**
     * Da los kudos a las dos personas.
     *
     * @return list<array{reason: string, label: string, kudos_amount: int}> Solo las recompensas de la primera.
     */
    public function processConnection(User $user, User $other): array
    {
        $rewards = [];

        foreach ([[$user, $other], [$other, $user]] as [$receiver, $contact]) {
            $rewards[] = $this->award($receiver, config('kudos.rewards.connection'), KudosTransaction::REASON_CONNECTION, [$receiver->id, $contact->id], User::class, $contact->id);
            $this->badges->award($receiver, [UserBadge::SOULMATE]);
        }

        return $rewards[0];
    }

    public function processProposalAccepted(User $user, string $proposalId): void
    {
        $this->award($user, config('kudos.rewards.proposal_accepted'), KudosTransaction::REASON_PROPOSAL, [$proposalId], Proposal::class, $proposalId);
        $this->badges->award($user, [UserBadge::TREASURE_HUNTER]);
    }

    /**
     * @return list<array{reason: string, label: string, kudos_amount: int}>
     */
    private function awardCategory(User $user, string $itemId): array
    {
        $category = Item::withTrashed()->whereKey($itemId)->sole()->category;

        $hasOtherRatings = Vote::where('user_id', $user->id)
            ->whereIn('type', Vote::RATED_TYPES)
            ->where('item_id', '!=', $itemId)
            ->whereIn('item_id', Item::withTrashed()->where('category_id', $category->id)->select('id'))
            ->exists();

        if ($hasOtherRatings) {
            return [];
        }

        return $this->award($user, config('kudos.rewards.first_rating_in_category'), KudosTransaction::REASON_CATEGORY, [$user->id, $category->id], Category::class, $category->id, $category->name);
    }

    /**
     * Da todos los hitos alcanzados y no cobrados: quien ya los había pasado, o ha importado sus notas,
     * los recibe con su siguiente valoración.
     *
     * @return list<array{reason: string, label: string, kudos_amount: int}>
     */
    private function awardMilestones(User $user): array
    {
        $ratings = Vote::where('user_id', $user->id)->whereIn('type', Vote::RATED_TYPES)->count();
        $reason = KudosTransaction::REASON_MILESTONE;
        // De una vez: casi ningún voto alcanza un hito nuevo, y award() probaría a insertar cada uno de los pasados.
        $rewarded = $user->kudosTransactions()->where('reason', $reason)->pluck('action_key');
        $rewards = [];

        foreach (config('kudos.rewards.rating_milestones') as $milestone => $amount) {
            if ($ratings >= $milestone && ! $rewarded->contains($this->actionKey($reason, [$user->id, $milestone]))) {
                $rewards = [...$rewards, ...$this->award($user, $amount, $reason, [$user->id, $milestone], User::class, $user->id, $milestone)];
            }
        }

        return $rewards;
    }

    /**
     * Pone en fila las recompensas que dependen de cuánto lleva hecho la persona: sin esto, dos votos a la vez
     * no se verían entre sí y un hito podría perderse. NO KEY UPDATE y no lockForUpdate(): el INSERT en votes ya
     * tiene un KEY SHARE sobre la fila por la FK, y dos votos simultáneos se esperarían el uno al otro.
     */
    private function serializeRewards(User $user): void
    {
        User::whereKey($user->id)->lock('for no key update')->value('id');
    }

    /**
     * Da los kudos una sola vez: el motivo y los identificadores forman `action_key`, que es única en la tabla.
     * `$labelDetail` es el de KudosTransaction::label().
     *
     * @return list<array{reason: string, label: string, kudos_amount: int}> Vacío si ya se habían dado.
     */
    private function award(User $user, int $amount, string $reason, array $identifiers, string $referenceType, string $referenceId, int|string|null $labelDetail = null): array
    {
        return DB::transaction(function () use ($user, $amount, $reason, $identifiers, $referenceType, $referenceId, $labelDetail) {
            $inserted = KudosTransaction::query()->insertOrIgnore([
                'id' => Str::uuid(),
                'user_id' => $user->id,
                'kudos_amount' => $amount,
                'reason' => $reason,
                'action_key' => $this->actionKey($reason, $identifiers),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return [];
            }

            $user->increment('total_kudos', $amount);

            // El total se relee: el del modelo puede ser anterior a otra recompensa dada a la vez.
            $total = User::whereKey($user->id)->value('total_kudos');
            $level = KudosLevel::current($total);

            if ($total - $amount < $level['min_kudos']) {
                $user->notify(new LevelReachedNotification($level));
            }

            return [['reason' => $reason, 'label' => KudosTransaction::label($reason, $labelDetail), 'kudos_amount' => $amount]];
        });
    }

    private function computeStreak(int $currentStreak, ?CarbonImmutable $lastDate, CarbonImmutable $today): int
    {
        if (! $lastDate) {
            return 1;
        }
        $diffDays = (int) $lastDate->diffInDays($today, false);
        if ($diffDays === 0) {
            return max(1, $currentStreak);
        }
        if ($diffDays === 1) {
            return max(1, $currentStreak + 1);
        }

        return 1;
    }

    /**
     * @return array{amount: int, base: int, multiplier: int, is_critical: bool}
     */
    private function getDailyLoginReward(int $streak): array
    {
        $rewards = config('kudos.rewards.daily_login_streak');
        $config = $rewards[min($streak, count($rewards))];
        $isCritical = random_int(1, 100) <= $config['bonus_chance'];
        $multiplier = $isCritical ? $config['bonus_multiplier'] : 1;

        return [
            'amount' => $config['base'] * $multiplier,
            'base' => $config['base'],
            'multiplier' => $multiplier,
            'is_critical' => $isCritical,
        ];
    }

    private function actionKey(string $reason, array $identifiers): string
    {
        return implode(':', [$reason, ...$identifiers]);
    }
}

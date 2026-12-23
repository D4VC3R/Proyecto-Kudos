<?php

namespace App\Services\Account;

use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\Proposal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KudosService
{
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

            $isNewRecord = false;
            if ($newStreak > $lockedUser->max_login_streak_count) {
                $lockedUser->max_login_streak_count = $newStreak;
                $isNewRecord = true;
            }

            $lockedUser->last_login_streak_date = $todayYmd;
            $lockedUser->save();

            $rewardData = $this->getDailyLoginReward($newStreak);
            $kudosAmount = $rewardData['amount'];

            $reason = KudosTransaction::REASON_DAILY_LOGIN;
            $actionKey = $this->buildActionKey($reason, $lockedUser->id, $todayYmd);

            $awarded = $this->awardIfFirst(
                user: $lockedUser,
                amount: $kudosAmount,
                reason: $reason,
                actionKey: $actionKey,
                referenceType: User::class,
                referenceId: $lockedUser->id
            );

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
     * Recompensa cuando un usuario vota por primera vez un ítem, con rendimientos decrecientes y un tope diario.
     *
     * @return int Los kudos otorgados.
     */
    public function processFirstTimeVote(User $user, string $itemId): int
    {
        $reason = KudosTransaction::REASON_VOTE;
        $actionKey = $this->buildActionKey($reason, $user->id, $itemId);

        // Un ítem que ya dio kudos (voto borrado y repetido) no gasta el cupo diario: el cupo cuenta recompensas nuevas.
        if (KudosTransaction::where('action_key', $actionKey)->exists()) {
            return 0;
        }

        $amount = $this->calculateVoteReward($user);

        if ($amount <= 0) {
            return 0; // Límite alcanzado
        }

        $awarded = $this->awardIfFirst($user, $amount, $reason, $actionKey, Item::class, $itemId);

        if (! $awarded) {
            // Otra petición se ha llevado la recompensa: se devuelve el hueco del cupo.
            Cache::decrement($this->voteCounterKey($user));
        }

        return $awarded ? $amount : 0;
    }

    public function processProposalAccepted(User $user, string $proposalId): bool
    {
        $reason = KudosTransaction::REASON_PROPOSAL;
        $amount = config('kudos.rewards.proposal_accepted');
        $actionKey = $this->buildActionKey($reason, $proposalId);

        return $this->awardIfFirst($user, $amount, $reason, $actionKey, Proposal::class, $proposalId);
    }

    /**
     * Da los kudos una sola vez por `action_key`, que es única en la tabla.
     */
    private function awardIfFirst(User $user, int $amount, string $reason, string $actionKey, string $referenceType, string $referenceId): bool
    {
        return DB::transaction(function () use ($user, $amount, $reason, $actionKey, $referenceType, $referenceId) {
            $inserted = KudosTransaction::query()->insertOrIgnore([
                'id' => Str::uuid(),
                'user_id' => $user->id,
                'kudos_amount' => $amount,
                'reason' => $reason,
                'action_key' => $actionKey,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $user->increment('total_kudos', $amount);

            return true;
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
        $base = $config['base'];
        $reward = $base;
        $multiplier = 1;
        $isCritical = false;

        if (random_int(1, 100) <= $config['bonus_chance']) {
            $multiplier = $config['bonus_multiplier'];
            $reward = $base * $multiplier;
            $isCritical = true;
        }

        return [
            'amount' => $reward,
            'base' => $base,
            'multiplier' => $multiplier,
            'is_critical' => $isCritical,
        ];
    }

    private function voteCounterKey(User $user): string
    {
        return "user:{$user->id}:votes_today";
    }

    private function calculateVoteReward(User $user): int
    {
        $cacheKey = $this->voteCounterKey($user);

        if (Cache::add($cacheKey, 1, now()->endOfDay())) {
            $votesToday = 1;
        } else {
            $votesToday = Cache::increment($cacheKey);
        }

        $config = config('kudos.voting');

        if ($votesToday > $config['daily_cap']) {
            return 0; // Limite
        }

        if ($votesToday > $config['diminishing_returns']['threshold']) {
            return $config['diminishing_returns']['new_reward'];
        }

        return $config['reward'];
    }

    private function buildActionKey(string ...$identifiers): string
    {
        return implode(':', $identifiers);
    }
}

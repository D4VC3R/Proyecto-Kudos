<?php

namespace App\Services\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\Vote;

/**
 * Lo que da kudos, con las cantidades de `config/kudos.php`: quien lo enseña no las repite.
 */
class KudosRewardsService
{
    /**
     * `max_kudos_amount` es null si la cantidad es fija. `progress` solo está en las que se acaban: cuántas ha gastado
     * la persona, las haya cobrado o no, porque lo que hizo antes de que existiera la recompensa ya no la da.
     *
     * @return list<array{reason: string, name: string, description: string, kudos_amount: int, max_kudos_amount: int|null, progress: array{current: int, goal: int}|null}>
     */
    public function forUser(User $user): array
    {
        $rewards = config('kudos.rewards');
        $milestones = $rewards['rating_milestones'];
        $lists = $rewards['list_published'];
        $streak = $rewards['daily_login_streak'];
        $earned = $user->kudosTransactions()
            ->whereIn('reason', [KudosTransaction::REASON_MILESTONE, KudosTransaction::REASON_IMPORT, KudosTransaction::REASON_PROFILE, KudosTransaction::REASON_LIST_PUBLISHED])
            ->groupBy('reason')
            ->selectRaw('reason, count(*) as total')
            ->pluck('total', 'reason');
        $times = fn (string $reason) => (int) ($earned[$reason] ?? 0);

        return [
            $this->reward(KudosTransaction::REASON_VOTE, 'Valora un título', 'La primera vez que le pones nota.', config('kudos.voting.reward')),
            $this->reward(KudosTransaction::REASON_WISHLIST_RATED, 'Valora un título de tu wishlist', 'Se suman a los de valorarlo.', $rewards['wishlist_rated']),
            $this->reward(
                KudosTransaction::REASON_CATEGORY, 'Estrena una categoría', 'Con tu primera valoración en ella.', $rewards['first_rating_in_category'],
                progress: $this->categoriesProgress($user),
            ),
            $this->reward(
                KudosTransaction::REASON_MILESTONE, 'Alcanza un hito de valoraciones', 'Al llegar a '.collect(array_keys($milestones))->join(', ', ' y ').'.', min($milestones), max($milestones),
                ['current' => $times(KudosTransaction::REASON_MILESTONE), 'goal' => count($milestones)],
            ),
            $this->reward(KudosTransaction::REASON_REVIEW, 'Escribe una reseña', 'Una vez por título.', $rewards['review']),
            $this->reward(
                KudosTransaction::REASON_LIST_PUBLISHED, 'Publica una lista', "Las {$lists['max_lists']} primeras, si son públicas y tienen {$lists['min_items']} títulos o más.", $lists['amount'],
                progress: ['current' => $times(KudosTransaction::REASON_LIST_PUBLISHED), 'goal' => $lists['max_lists']],
            ),
            $this->reward(KudosTransaction::REASON_LIST_LIKED, 'Recibe un «me gusta» en una lista', 'Una vez por persona y lista.', $rewards['list_liked']),
            $this->reward(KudosTransaction::REASON_CONNECTION, 'Conecta con alguien', 'Una vez por persona.', $rewards['connection']),
            $this->reward(KudosTransaction::REASON_PROPOSAL, 'Propón un título', 'Cuando se acepta tu propuesta.', $rewards['proposal_accepted']),
            $this->reward(
                KudosTransaction::REASON_DAILY_LOGIN, 'Entra cada día', 'Más cuantos más días seguidos, y a veces se multiplica.',
                min(array_column($streak, 'base')),
                max(array_map(fn (array $day) => $day['base'] * $day['bonus_multiplier'], $streak)),
            ),
            $this->reward(
                KudosTransaction::REASON_PROFILE, 'Completa tu perfil', 'Con foto y biografía.', $rewards['profile_completed'],
                progress: $this->once($times(KudosTransaction::REASON_PROFILE) > 0 || $user->profile->isComplete()),
            ),
            $this->reward(
                KudosTransaction::REASON_IMPORT, 'Importa tus notas', 'Con la primera importación que guarda algún título.', $rewards['first_import'],
                progress: $this->once($times(KudosTransaction::REASON_IMPORT) > 0 || $user->voteImports()->completedWithTitles()->exists()),
            ),
        ];
    }

    /**
     * Cuentan todas las valoraciones, también las importadas, como al dar los hitos.
     *
     * @return array{current: int, goal: int, kudos_amount: int}|null Null si ya los ha pasado todos.
     */
    public function nextMilestone(User $user): ?array
    {
        $ratings = $user->votes()->whereIn('type', Vote::RATED_TYPES)->count();

        foreach (config('kudos.rewards.rating_milestones') as $goal => $amount) {
            if ($ratings < $goal) {
                return ['current' => $ratings, 'goal' => $goal, 'kudos_amount' => $amount];
            }
        }

        return null;
    }

    /**
     * Una categoría está gastada si ya dio sus kudos, aunque después se borrase el voto, o si tiene alguna valoración.
     *
     * @return array{current: int, goal: int}
     */
    private function categoriesProgress(User $user): array
    {
        $rated = Item::withTrashed()->whereIn('id', $user->votes()->whereIn('type', Vote::RATED_TYPES)->select('item_id'));
        $rewarded = $user->kudosTransactions()->where('reason', KudosTransaction::REASON_CATEGORY);

        return [
            'current' => Category::active()
                ->where(fn ($query) => $query->whereIn('id', $rated->select('category_id'))->orWhereIn('id', $rewarded->select('reference_id')))
                ->count(),
            'goal' => Category::active()->count(),
        ];
    }

    /**
     * @return array{current: int, goal: int}
     */
    private function once(bool $done): array
    {
        return ['current' => (int) $done, 'goal' => 1];
    }

    /**
     * @param  array{current: int, goal: int}|null  $progress
     */
    private function reward(string $reason, string $name, string $description, int $amount, ?int $maxAmount = null, ?array $progress = null): array
    {
        return [
            'reason' => $reason,
            'name' => $name,
            'description' => $description,
            'kudos_amount' => $amount,
            'max_kudos_amount' => $maxAmount,
            'progress' => $progress,
        ];
    }
}

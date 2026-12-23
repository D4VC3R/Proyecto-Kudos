<?php

namespace App\Services\Account;

use App\Models\Proposal;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Facades\DB;

/**
 * Estadísticas del perfil de un usuario (votos por tipo, nota media, categoría favorita, propuestas, comentarios y rachas).
 */
class UserStatisticsService
{
    /**
     * Devuelve las estadísticas del usuario con dos consultas: los recuentos en una y la categoría favorita en otra.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        // Un solo recorrido de los votos del usuario; las propuestas aceptadas y los comentarios van como subconsultas.
        $counts = DB::selectOne(
            'SELECT COUNT(*) FILTER (WHERE type = ?) AS total_votes,
                    COUNT(*) FILTER (WHERE type = ?) AS total_want,
                    COUNT(*) FILTER (WHERE type IN (?, ?)) AS total_not_interested,
                    AVG(score) FILTER (WHERE type = ?) AS average_score,
                    (SELECT COUNT(*) FROM proposals WHERE creator_id = ? AND status = ? AND deleted_at IS NULL) AS accepted_proposals,
                    (SELECT COUNT(*) FROM item_comments WHERE user_id = ? AND deleted_at IS NULL) AS total_comments
             FROM votes WHERE user_id = ?',
            [
                Vote::TYPE_VOTE,
                Vote::TYPE_WANT,
                ...Vote::NOT_INTERESTED_TYPES,
                Vote::TYPE_VOTE,
                $user->id,
                Proposal::STATUS_ACCEPTED,
                $user->id,
                $user->id,
            ]
        );

        $favoriteCategory = DB::table('votes')
            ->join('items', 'votes.item_id', '=', 'items.id')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->where('votes.user_id', $user->id)
            ->where('votes.type', Vote::TYPE_VOTE)
            ->groupBy('categories.id', 'categories.name')
            ->orderByRaw('COUNT(*) DESC')
            ->value('categories.name');

        $totalNotInterested = (int) $counts->total_not_interested;
        $averageScore = $counts->average_score;

        return [
            'total_votes' => (int) $counts->total_votes,
            'total_skips' => $totalNotInterested, // alias heredado de total_not_interested (R7)
            'total_want' => (int) $counts->total_want,
            'total_not_interested' => $totalNotInterested,
            'average_score' => $averageScore === null ? null : round((float) $averageScore, 1),
            'average_rating' => $averageScore === null ? null : round($averageScore * 10, 1),
            'favorite_category' => $favoriteCategory,
            'accepted_proposals' => (int) $counts->accepted_proposals,
            'total_comments' => (int) $counts->total_comments,
            'current_login_streak' => $user->login_streak_count,
            'max_login_streak' => $user->max_login_streak_count,
            'total_kudos' => $user->total_kudos,
        ];
    }
}

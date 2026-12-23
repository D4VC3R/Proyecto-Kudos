<?php

namespace App\Services\Social;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Seguir perfiles públicos. Si el perfil deja de verse (privado, suspendido o con un bloqueo), la fila de `follows` se
 * queda y es la lectura la que lo quita: así los seguidores vuelven con él, y a quien bloquean no le desaparece nada de su
 * exportación que se lo diga.
 */
class FollowService
{
    public function __construct(private readonly UserBlockService $userBlockService) {}

    /**
     * Personas cuya actividad pública puede ver el usuario, las siga o no.
     *
     * @return Builder<User>
     */
    public function visibleTo(User $viewer): Builder
    {
        return User::query()
            ->withPublicProfile()
            ->notCurrentlyBanned()
            ->whereKeyNot($viewer->id)
            ->whereNotIn('users.id', $this->userBlockService->blockedIds($viewer));
    }

    public function canFollow(User $viewer, User $user): bool
    {
        return $this->visibleTo($viewer)->whereKey($user->id)->exists();
    }

    /**
     * Seguidores de una persona, sin los que tienen un bloqueo con ella.
     */
    public function followersOf(User $user): BelongsToMany
    {
        return $user->followers()->whereNotIn('users.id', $this->userBlockService->blockedIds($user));
    }

    /**
     * Personas afines que aún no sigue, de más a menos. Sin el porcentaje: sale también de valoraciones que no son públicas.
     *
     * @return Collection<int, User>
     */
    public function suggestionsFor(User $viewer): Collection
    {
        return $this->visibleTo($viewer)
            ->select('users.*')
            ->join('user_affinities', 'user_affinities.affine_user_id', '=', 'users.id')
            ->where('user_affinities.user_id', $viewer->id)
            ->whereNotIn('users.id', DB::table('follows')->where('follower_id', $viewer->id)->select('followed_id'))
            ->whereNotIn('users.id', DB::table('soulmate_dismissals')->where('user_id', $viewer->id)->select('dismissed_user_id'))
            ->with('profile:id,user_id,avatar,is_public')
            ->orderByDesc('user_affinities.percentage')
            ->orderBy('users.id')
            ->limit(config('kudos.follows.suggestions'))
            ->get();
    }
}

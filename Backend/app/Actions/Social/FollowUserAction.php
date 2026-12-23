<?php

namespace App\Actions\Social;

use App\Models\User;
use App\Notifications\NewFollowerNotification;
use App\Services\Social\ConnectionService;
use App\Services\Social\FollowService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sigue a una persona con perfil público y la avisa. Es idempotente.
 */
class FollowUserAction
{
    public function __construct(
        private readonly ConnectionService $connectionService,
        private readonly FollowService $followService,
    ) {}

    /**
     * @throws ModelNotFoundException Si no se la puede seguir, como si no existiera: no se dice por qué.
     * @throws ValidationException Si ya sigue al máximo de personas.
     */
    public function execute(User $follower, User $followed): void
    {
        DB::transaction(function () use ($follower, $followed) {
            // Bloquea la fila de los dos: serializa el máximo y el aviso, y dos que se siguen a la vez no chocan.
            [$follower, $followed] = $this->connectionService->lockPair($follower, $followed);

            if ($follower->following()->whereKey($followed->id)->exists()) {
                return;
            }

            if (! $this->followService->canFollow($follower, $followed)) {
                throw (new ModelNotFoundException)->setModel(User::class, [$followed->id]);
            }

            $max = config('kudos.follows.max_following');

            if ($follower->following()->count() >= $max) {
                throw ValidationException::withMessages([
                    'user' => "Ya sigues a {$max} personas, el máximo. Deja de seguir a alguna para seguir a otra.",
                ]);
            }

            $follower->following()->attach($followed->id, ['created_at' => now()]);
            $this->notify($followed, $follower);
        });
    }

    /**
     * Un aviso por persona como mucho: dejar de seguir y volver a hacerlo no lo repite. `data` es text, de ahí el ::jsonb.
     */
    private function notify(User $followed, User $follower): void
    {
        $alreadyNotified = $followed->notifications()
            ->where('type', NewFollowerNotification::class)
            ->whereRaw("data::jsonb ->> 'follower_id' = ?", [$follower->id])
            ->exists();

        if (! $alreadyNotified) {
            $followed->notify(new NewFollowerNotification($follower));
        }
    }
}

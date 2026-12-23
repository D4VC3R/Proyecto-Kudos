<?php

namespace App\Actions\Social;

use App\Models\User;
use App\Services\Social\ConnectionService;
use Illuminate\Support\Facades\DB;

/**
 * Bloquea a una persona, sin avisarla, y rompe la conexión que tuvieran. Es idempotente.
 */
class BlockUserAction
{
    public function __construct(private readonly ConnectionService $connectionService) {}

    public function execute(User $blocker, User $blocked): void
    {
        DB::transaction(function () use ($blocker, $blocked) {
            // Lo primero, porque bloquea las filas de los dos. Sin conexión, el interés de la persona bloqueada se queda: si lo
            // perdiera, lo vería en su exportación.
            $this->connectionService->disconnect($blocker, $blocked);

            DB::table('user_blocks')->insertOrIgnore([
                'blocker_id' => $blocker->id,
                'blocked_id' => $blocked->id,
                'created_at' => now(),
            ]);

            $this->deleteNotifications($blocker, $blocked);
            $this->deleteNotifications($blocked, $blocker);
        }, 3);
    }

    /**
     * Borra los avisos de una persona sobre lo que hizo la otra: llevan su nombre y un extracto de su comentario.
     * `data` es text, de ahí el ::jsonb.
     */
    private function deleteNotifications(User $recipient, User $author): void
    {
        $recipient->notifications()
            ->where(fn ($query) => $query
                ->whereRaw("data::jsonb ->> 'liker_id' = ?", [$author->id])
                ->orWhereRaw("data::jsonb ->> 'follower_id' = ?", [$author->id])
                ->orWhereRaw("data::jsonb ->> 'comment_id' IN (SELECT id::text FROM item_comments WHERE user_id = ?)", [$author->id]))
            ->delete();
    }
}

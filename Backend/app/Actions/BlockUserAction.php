<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Bloquea a una persona, sin avisarla. Es idempotente.
 */
class BlockUserAction
{
    public function execute(User $blocker, User $blocked): void
    {
        DB::transaction(function () use ($blocker, $blocked) {
            DB::table('user_blocks')->insertOrIgnore([
                'blocker_id' => $blocker->id,
                'blocked_id' => $blocked->id,
                'created_at' => now(),
            ]);

            $this->deleteNotifications($blocker, $blocked);
            $this->deleteNotifications($blocked, $blocker);
        });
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
                ->orWhereRaw("data::jsonb ->> 'comment_id' IN (SELECT id::text FROM item_comments WHERE user_id = ?)", [$author->id]))
            ->delete();
    }
}

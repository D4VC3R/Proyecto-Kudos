<?php

namespace App\Actions\Lists;

use App\Models\User;
use App\Models\UserList;
use App\Notifications\ListLikedNotification;
use Illuminate\Support\Facades\DB;

/**
 * Da o quita el "me gusta" de una lista: idempotente, mantiene `likes_count` y avisa al dueño.
 */
class LikeListAction
{
    /**
     * @return array{liked: bool, likes_count: int}
     */
    public function execute(UserList $list, User $user, bool $liked = true): array
    {
        return DB::transaction(function () use ($list, $user, $liked) {
            // Bloquea la lista: serializa los "me gusta" simultáneos (recuento y aviso sin duplicados).
            UserList::query()->whereKey($list->getKey())->lockForUpdate()->first();

            $like = ['user_id' => $user->id, 'list_id' => $list->id];
            $changed = $liked
                ? DB::table('list_likes')->insertOrIgnore([...$like, 'created_at' => now()])
                : DB::table('list_likes')->where($like)->delete();

            $count = DB::table('list_likes')->where('list_id', $list->id)->count();
            // Con DB::table para no tocar updated_at: un "me gusta" no es una edición (la portada ordena por updated_at).
            DB::table('lists')->where('id', $list->id)->update(['likes_count' => $count]);

            if ($liked && $changed > 0 && ! $list->is_editorial) {
                $this->notifyOwner($list, $user);
            }

            return ['liked' => $liked, 'likes_count' => $count];
        });
    }

    /**
     * Avisa al dueño como mucho 1 vez al día (día natural en la zona de la app) por lista: quitar y volver
     * a dar "me gusta" el mismo día no repite el aviso. `data` es `text`, de ahí el `::jsonb`.
     */
    private function notifyOwner(UserList $list, User $liker): void
    {
        $owner = $list->user;

        if ($owner === null || $owner->id === $liker->id) {
            return;
        }

        $alreadyNotified = $owner->notifications()
            ->where('type', ListLikedNotification::class)
            ->whereRaw("data::jsonb ->> 'list_id' = ?", [$list->id])
            ->where('created_at', '>=', now()->startOfDay())
            ->exists();

        if (! $alreadyNotified) {
            $owner->notify(new ListLikedNotification($list, $liker));
        }
    }
}

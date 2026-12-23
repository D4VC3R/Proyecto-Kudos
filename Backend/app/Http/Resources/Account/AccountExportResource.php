<?php

namespace App\Http\Resources\Account;

use App\Models\User;
use App\Models\UserList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Exportación de los datos de un usuario (RGPD: acceso y portabilidad).
 * Recibe el usuario con las relaciones ya cargadas (ProfileController::export) y no hace consultas.
 * Nunca incluye la contraseña, el código de recuperación ni el token de sesión.
 *
 * @mixin User
 */
class AccountExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'id' => $this->id,
                'name' => $this->name,
                'username' => $this->username,
                'email' => $this->email,
                'email_verified_at' => $this->email_verified_at?->toIso8601String(),
                'privacy_accepted_at' => $this->privacy_accepted_at?->toIso8601String(),
                'total_kudos' => (int) $this->total_kudos,
                'comparison_code' => $this->comparison_code,
                'created_at' => $this->created_at?->toIso8601String(),
            ],
            'profile' => $this->profile === null ? null : [
                'avatar' => $this->profile->avatar,
                'biography' => $this->profile->biography,
                'city' => $this->profile->city,
                'birthdate' => $this->profile->birthdate?->format('Y-m-d'),
                'social_links' => $this->profile->social_links,
                'interests' => $this->profile->interests ?? [],
                'is_public' => (bool) $this->profile->is_public,
                'show_dna' => (bool) $this->profile->show_dna,
                'soulmates_enabled' => (bool) $this->profile->soulmates_enabled,
                'wishlist_matches_enabled' => (bool) $this->profile->wishlist_matches_enabled,
                'ratings_visible_to_connections' => (bool) $this->profile->ratings_visible_to_connections,
                'age_group_changed_at' => $this->profile->age_group_changed_at?->toIso8601String(),
                'last_age_group' => $this->profile->last_age_group,
            ],
            'votes' => $this->votes->map(fn ($vote) => [
                'item_id' => $vote->item_id,
                'item_name' => $vote->item?->name,
                'category' => $vote->item?->category?->slug,
                'type' => $vote->type,
                /** @var float|null */
                'score' => $vote->score,
                'rating' => $vote->rating,
                'imported_at' => $vote->imported_at?->toIso8601String(),
                'created_at' => $vote->created_at?->toIso8601String(),
                'updated_at' => $vote->updated_at?->toIso8601String(),
            ])->values()->all(),
            'comments' => $this->comments->map(fn ($comment) => [
                'id' => $comment->id,
                'item_id' => $comment->item_id,
                'item_name' => $comment->item?->name,
                'parent_id' => $comment->parent_id,
                'is_review' => $comment->vote_id !== null,
                'content' => $comment->content,
                'is_hidden' => (bool) $comment->is_hidden,
                'hidden_reason' => $comment->hidden_reason,
                'created_at' => $comment->created_at?->toIso8601String(),
                'updated_at' => $comment->updated_at?->toIso8601String(),
                'deleted_at' => $comment->deleted_at?->toIso8601String(),
            ])->values()->all(),
            'lists' => $this->lists->map(fn ($list) => [
                'id' => $list->id,
                'title' => $list->title,
                'slug' => $list->slug,
                'description' => $list->description,
                'visibility' => $list->visibility,
                'is_ranked' => (bool) $list->is_ranked,
                'likes_count' => (int) $list->likes_count,
                'created_at' => $list->created_at?->toIso8601String(),
                'updated_at' => $list->updated_at?->toIso8601String(),
                'deleted_at' => $list->deleted_at?->toIso8601String(),
                'items' => $list->listItems->map(fn ($entry) => [
                    'item_id' => $entry->item_id,
                    'item_name' => $entry->item?->name,
                    'position' => $entry->position,
                    'note' => $entry->note,
                ])->values()->all(),
            ])->values()->all(),
            // De una lista ajena que ya no es visible (privada o borrada) solo se exporta el "me gusta", no su contenido.
            'liked_lists' => $this->likedLists->map(function ($list) {
                $visible = $list->user_id === $this->id
                    || ($list->visibility !== UserList::VISIBILITY_PRIVATE && ! $list->trashed());

                return [
                    'list_id' => $list->id,
                    'title' => $visible ? $list->title : null,
                    'slug' => $visible ? $list->slug : null,
                    'liked_at' => $list->pivot->created_at ? Carbon::parse($list->pivot->created_at)->toIso8601String() : null,
                ];
            })->values()->all(),
            // Solo los bloqueos hechos: los recibidos son datos de otra persona.
            'blocked_users' => $this->blockedUsers->map(fn ($blocked) => [
                'user_id' => $blocked->id,
                'username' => $blocked->username,
                'blocked_at' => Carbon::parse($blocked->pivot->created_at)->toIso8601String(),
            ])->values()->all(),
            // Solo a quién sigue: quién lo sigue es dato de la otra persona.
            'following' => $this->following->map(fn ($followed) => [
                'user_id' => $followed->id,
                'username' => $followed->username,
                'followed_at' => Carbon::parse($followed->pivot->created_at)->toIso8601String(),
            ])->values()->all(),
            'dismissed_soulmates' => $this->dismissedSoulmates->map(fn ($dismissed) => [
                'user_id' => $dismissed->id,
                'username' => $dismissed->username,
                'dismissed_at' => Carbon::parse($dismissed->pivot->created_at)->toIso8601String(),
            ])->values()->all(),
            'connections' => $this->connections->map(fn ($connection) => [
                'user_id' => $connection->id,
                'username' => $connection->username,
                'connected_at' => $connection->connected_at->toIso8601String(),
            ])->values()->all(),
            // Solo los intereses propios: que alguien se haya interesado por el usuario no se le dice.
            'connection_interests' => $this->connectionInterests->map(fn ($target) => [
                'user_id' => $target->id,
                'username' => $target->username,
                'created_at' => Carbon::parse($target->pivot->created_at)->toIso8601String(),
            ])->values()->all(),
            'broken_connections' => $this->brokenConnections->map(fn ($target) => [
                'user_id' => $target->id,
                'username' => $target->username,
                'broken_at' => Carbon::parse($target->pivot->created_at)->toIso8601String(),
            ])->values()->all(),
            // Solo los enviados: los recibidos son datos de la otra persona.
            'sent_messages' => $this->sentMessages->map(fn ($message) => [
                'recipient_id' => $message->recipient_id,
                'recipient_username' => $message->recipient_username,
                'body' => $message->body,
                'item_id' => $message->item_id,
                'item_name' => $message->item?->name,
                'created_at' => $message->created_at->toIso8601String(),
            ])->values()->all(),
            'proposals' => $this->proposals->map(fn ($proposal) => [
                'id' => $proposal->id,
                'name' => $proposal->name,
                'description' => $proposal->description,
                'category' => $proposal->category?->slug,
                'status' => $proposal->status,
                'created_at' => $proposal->created_at?->toIso8601String(),
                'deleted_at' => $proposal->deleted_at?->toIso8601String(),
            ])->values()->all(),
            // Solo el resumen: las filas del archivo son temporales.
            'vote_imports' => $this->voteImports->map(fn ($import) => [
                'source' => $import->source,
                'status' => $import->status,
                'summary' => $import->summary,
                'created_items' => $import->created_items,
                'created_at' => $import->created_at?->toIso8601String(),
                'finished_at' => $import->finished_at?->toIso8601String(),
            ])->values()->all(),
            'kudos_transactions' => $this->kudosTransactions->map(fn ($transaction) => [
                'kudos_amount' => $transaction->kudos_amount,
                'reason' => $transaction->reason,
                'created_at' => $transaction->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}

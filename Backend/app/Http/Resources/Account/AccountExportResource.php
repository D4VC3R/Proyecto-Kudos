<?php

namespace App\Http\Resources\Account;

use App\Models\User;
use App\Models\UserList;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Exportación de los datos de un usuario (RGPD: acceso y portabilidad).
 * Recibe el usuario con relations() y con las conexiones y los mensajes enviados ya cargados: no hace consultas.
 * Nunca incluye la contraseña, el código de recuperación, el token de sesión ni las claves de los dispositivos.
 *
 * @mixin User
 */
class AccountExportResource extends JsonResource
{
    /**
     * Relaciones que hay que cargar antes, en el orden en que se exportan. Incluyen lo borrado que aún se guarda.
     *
     * @return array<int|string, string|Closure>
     */
    public static function relations(): array
    {
        $withTrashed = fn ($query) => $query->withTrashed();

        return [
            'profile',
            'votes' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'votes.item' => $withTrashed,
            'votes.item.category:id,slug',
            'comments' => fn ($query) => $query->withTrashed()->orderBy('created_at')->orderBy('id'),
            'comments.item' => $withTrashed,
            'lists' => fn ($query) => $query->withTrashed()->orderBy('created_at')->orderBy('id'),
            'lists.listItems.item' => $withTrashed,
            'likedLists' => fn ($query) => $query->withTrashed()->orderBy('list_likes.created_at'),
            'blockedUsers' => fn ($query) => $query->orderBy('user_blocks.created_at'),
            'following' => fn ($query) => $query->orderBy('follows.created_at'),
            'dismissedSoulmates' => fn ($query) => $query->orderBy('soulmate_dismissals.created_at'),
            'connectionInterests' => fn ($query) => $query->orderBy('connection_interests.created_at'),
            'brokenConnections' => fn ($query) => $query->orderBy('connection_breaks.created_at'),
            'proposals' => fn ($query) => $query->withTrashed()->orderBy('created_at')->orderBy('id'),
            'proposals.category:id,slug',
            'kudosTransactions' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'badges' => fn ($query) => $query->orderBy('earned_at')->orderBy('badge'),
            'voteImports' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'pushSubscriptions' => fn ($query) => $query->orderBy('id'),
        ];
    }

    public function toArray(Request $request): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'id' => $this->id,
                'name' => $this->username,
                'username' => $this->username,
                'email' => $this->email,
                'privacy_accepted_at' => $this->privacy_accepted_at?->toIso8601String(),
                'total_kudos' => $this->total_kudos,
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
                'watch_provider_ids' => $this->profile->watch_provider_ids ?? [],
                'is_public' => $this->profile->is_public,
                'show_dna' => $this->profile->show_dna,
                'soulmates_enabled' => $this->profile->soulmates_enabled,
                'wishlist_matches_enabled' => $this->profile->wishlist_matches_enabled,
                'ratings_visible_to_connections' => $this->profile->ratings_visible_to_connections,
                'push_connections' => (bool) $this->profile->push_connections,
                'push_messages' => (bool) $this->profile->push_messages,
                'push_releases' => (bool) $this->profile->push_releases,
                'push_offer_dismissed' => $this->profile->push_offer_dismissed,
                'getting_started_dismissed' => $this->profile->getting_started_dismissed,
                'social_settings_decided' => $this->profile->social_settings_decided,
                'age_group_changed_at' => $this->profile->age_group_changed_at?->toIso8601String(),
                'last_age_group' => $this->profile->last_age_group,
            ],
            'votes' => $this->votes->map(fn ($vote) => [
                'item_id' => $vote->item_id,
                'item_name' => $vote->item?->name,
                'category' => $vote->item?->category?->slug,
                'type' => $vote->type,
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
            'blocked_users' => $this->people($this->blockedUsers, 'blocked_at'),
            // Solo a quién sigue: quién lo sigue es dato de la otra persona.
            'following' => $this->people($this->following, 'followed_at'),
            'dismissed_soulmates' => $this->people($this->dismissedSoulmates, 'dismissed_at'),
            'connections' => $this->connections->map(fn ($connection) => [
                'user_id' => $connection->id,
                'username' => $connection->username,
                'connected_at' => $connection->connected_at->toIso8601String(),
            ])->values()->all(),
            // Solo los intereses propios: que alguien se haya interesado por el usuario no se le dice.
            'connection_interests' => $this->people($this->connectionInterests, 'created_at'),
            'broken_connections' => $this->people($this->brokenConnections, 'broken_at'),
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
            'badges' => BadgeResource::collection($this->badges),
            // Sin sus claves: con ellas se podría cifrar un aviso para ese dispositivo.
            'push_subscriptions' => $this->pushSubscriptions->map(fn ($subscription) => [
                'endpoint' => $subscription->endpoint,
                'created_at' => $subscription->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, User>  $people  Con la fecha en la tabla intermedia.
     * @return list<array<string, string|null>>
     */
    private function people(Collection $people, string $dateKey): array
    {
        return $people->map(fn (User $person) => [
            'user_id' => $person->id,
            'username' => $person->username,
            $dateKey => Carbon::parse($person->pivot->created_at)->toIso8601String(),
        ])->values()->all();
    }
}

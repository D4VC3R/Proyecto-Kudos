<?php

namespace App\Services\Social;

use App\Jobs\PushNewMessageJob;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Message;
use App\Models\User;
use App\Services\Account\PushSender;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Chat privado entre personas conectadas. Todo empieza por comprobar la conexión, y sin ella el error es siempre el mismo:
 * no dice si la otra persona rompió, bloqueó, desactivó «Almas gemelas» o está suspendida.
 *
 * Si borró su cuenta, quien se queda conserva la conversación solo para leerla: ya no hay persona por la que pedirla, así que
 * se identifica con el id de la propia conversación.
 */
class ChatService
{
    public function __construct(
        private readonly ConnectionService $connectionService,
        private readonly AffinityService $affinityService,
    ) {}

    /**
     * Conversaciones con mensajes que el usuario puede leer, con el último y los que no ha leído.
     *
     * @return Builder<Conversation>
     */
    public function conversationsOf(User $user): Builder
    {
        $lastMessage = DB::table('messages')
            ->select('body AS last_body', 'sender_id AS last_sender_id', 'created_at AS last_message_at')
            ->whereColumn('conversation_id', 'conversations.id')
            ->orderByDesc('position')
            ->limit(1);

        return $this->readableBy($user)
            ->joinLateral($lastMessage, 'last_message')
            ->select('conversations.*', 'last_message.*')
            ->selectSub($this->unread($user), 'unread_count')
            ->withCasts(['last_message_at' => 'datetime'])
            ->orderByDesc('last_message_at')
            ->orderBy('conversations.id');
    }

    public function unreadCount(User $user): int
    {
        return (int) $this->readableBy($user)->joinLateral($this->unread($user), 'unread')->sum('unread.unread_count');
    }

    /**
     * La otra persona de la conversación (Conversation::partnerOf()).
     *
     * @param  string  $id  el suyo o, si borró su cuenta, el de la conversación
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function partner(User $user, string $id): User
    {
        return $this->leftTo($user)->find($id)?->partnerOf($user) ?? $this->connectedPartner($user, $id);
    }

    /**
     * Las mismas coincidencias que enseña «Almas gemelas»: solo el título. Los desacuerdos no salen, porque el aviso que se
     * acepta al activarla dice que no se ve el resto de los votos.
     *
     * @return Collection<int, Item>
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function matches(User $user, string $partnerId): Collection
    {
        $partner = $this->connectedPartner($user, $partnerId);
        $matches = $this->affinityService->matchesWithMany($user, [$partner->id], config('affinity.soulmates.matches'));

        return Item::query()->whereKey($matches->flatten()->all())->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Página de mensajes en orden: los posteriores a $after, los anteriores a $before o los últimos. La conexión y los
     * mensajes van en la misma consulta porque el frontend pregunta cada pocos segundos.
     *
     * @param  string  $id  como en partner()
     * @return array{conversation_id: string|null, messages: Collection<int, Message>, has_more: bool} sin conversation_id
     *                                                                                                 hasta el primer mensaje.
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function messages(User $user, string $id, ?int $before, ?int $after): array
    {
        $perPage = config('kudos.chat.messages_per_page');
        $page = DB::table('messages')
            ->whereColumn('conversation_id', 'conversations.id')
            ->when($before !== null, fn (QueryBuilder $query) => $query->where('position', '<', $before))
            ->when($after !== null, fn (QueryBuilder $query) => $query->where('position', '>', $after))
            ->orderBy('position', $after === null ? 'desc' : 'asc')
            ->limit($perPage + 1);

        // Sin conexión no hay filas; con conexión y sin mensajes hay una vacía.
        $rowsOf = fn (Builder $conversation) => $conversation
            ->whereKey($id)
            ->leftJoinLateral($page, 'page')
            ->select('page.*', 'conversations.id AS open_conversation_id')
            ->toBase()
            ->get();
        $rows = $rowsOf($this->connectedWithConversation($user))->whenEmpty(fn () => $rowsOf($this->leftTo($user)));

        if ($rows->isEmpty()) {
            throw $this->notFound();
        }

        $conversationId = $rows->first()->open_conversation_id;
        $rows = $rows->whereNotNull('id')->sortBy('position', descending: $after === null);

        return [
            'conversation_id' => $conversationId,
            'messages' => Message::hydrate($rows->take($perPage)->sortBy('position')->values()->all())->load($this->itemFor($user)),
            'has_more' => $rows->count() > $perPage,
        ];
    }

    /**
     * Envía un mensaje, que con $itemId recomienda un título. Repetir el envío con el mismo $clientId devuelve el que ya se guardó.
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function send(User $user, string $partnerId, string $clientId, #[SensitiveParameter] string $body, ?string $itemId = null): Message
    {
        $partner = $this->connectedPartner($user, $partnerId);

        $message = DB::transaction(function () use ($user, $partner, $clientId, $body, $itemId) {
            try {
                [$user, $partner] = User::lockPair($user, $partner);
            } catch (ModelNotFoundException) {
                throw $this->notFound();
            }

            // La conexión pudo dejar de tener efecto mientras esperaba.
            if (! $this->connectionService->areConnected($user, $partner)) {
                throw $this->notFound();
            }

            $conversation = Conversation::query()->open()->firstOrCreate($this->connectionService->pair($user, $partner));
            $sent = $conversation->messages()->where('sender_id', $user->id)->where('client_id', $clientId)->first();

            if ($sent !== null) {
                return $sent;
            }

            $conversation->increment('last_position');

            return $conversation->messages()->create([
                'sender_id' => $user->id,
                'client_id' => $clientId,
                'position' => $conversation->last_position,
                'body' => $body,
                'item_id' => $itemId,
            ]);
        }, 3);

        if ($message->wasRecentlyCreated && PushSender::isConfigured()) {
            // El mensaje ya está guardado: un fallo de la cola no debe parecer que no se ha enviado.
            rescue(function () use ($message) {
                PushNewMessageJob::dispatch($message->id)->delay(config('kudos.push.message_delay_seconds'));
            });
        }

        return $message->load($this->itemFor($user));
    }

    /**
     * Marca como leídos los mensajes hasta $position, incluido. Nunca retrocede.
     *
     * @param  string  $id  como en partner()
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function markRead(User $user, string $id, int $position): void
    {
        $conversation = $this->leftTo($user)->find($id)
            ?? Conversation::query()->open()
                ->where($this->connectionService->pair($user, $this->connectedPartner($user, $id)))
                ->first();

        if ($conversation === null) {
            return;
        }

        $column = $conversation->readColumnOf($user);
        Conversation::query()->whereKey($conversation->id)->update([$column => DB::raw("GREATEST({$column}, LEAST({$position}, last_position))")]);
    }

    /**
     * Borra un mensaje propio para las dos personas.
     *
     * @throws ModelNotFoundException si no están conectadas o el mensaje no es suyo.
     */
    public function delete(User $user, string $partnerId, string $messageId): void
    {
        $pair = $this->connectionService->pair($user, $this->connectedPartner($user, $partnerId));

        Conversation::query()->open()->where($pair)->firstOrFail()
            ->messages()->where('sender_id', $user->id)->findOrFail($messageId)
            ->delete();
    }

    /**
     * Borra del todo una conversación que dejó quien borró su cuenta (sus mensajes caen por la FK).
     *
     * @throws ModelNotFoundException<Conversation> si no es suya o la otra cuenta sigue existiendo.
     */
    public function deleteConversation(User $user, string $conversationId): void
    {
        $this->leftTo($user)->findOrFail($conversationId)->delete();
    }

    /**
     * Quita de sus conversaciones a quien va a borrar su cuenta: la otra persona las conserva, sin nada que lo identifique.
     * Las que en este momento no se ven (una suspensión, otro grupo de edad) se cierran para que no reaparezcan, y su plazo
     * empieza ahora. Las que no tienen mensajes o ya había dejado la otra persona no se tocan: caen con la cuenta.
     *
     * Quien llama tiene bloqueada su fila de `users`: así ningún envío se queda a medias.
     */
    public function leaveConversations(User $user): void
    {
        $ids = Conversation::query()->of($user)
            ->whereNotNull(['user_a_id', 'user_b_id'])
            ->whereHas('messages')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        Conversation::query()->whereKey($ids)->open()
            ->whereNotIn('id', $this->readableBy($user->fresh())->select('conversations.id'))
            ->update(['closed_at' => now()]);
        Message::query()->whereIn('conversation_id', $ids)->where('sender_id', $user->id)->update(['sender_id' => null]);
        foreach (['user_a_id', 'user_b_id'] as $column) {
            Conversation::query()->whereKey($ids)->where($column, $user->id)->update([$column => null]);
        }
    }

    /**
     * Mensajes enviados que siguen guardados, con su destinatario (null si borró su cuenta), para la exportación de los datos
     * propios.
     *
     * @return Collection<int, Message>
     */
    public function sentBy(User $user): Collection
    {
        return Message::query()
            ->with(['item' => fn (BelongsTo $item) => $item->withTrashed()])
            ->where('sender_id', $user->id)
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->leftJoin('users AS recipients', fn (JoinClause $join) => $join
                ->whereRaw('recipients.id = CASE WHEN user_a_id = sender_id THEN user_b_id ELSE user_a_id END'))
            ->orderBy('messages.created_at')
            ->orderBy('messages.conversation_id')
            ->orderBy('position')
            ->get(['messages.*', 'recipients.id AS recipient_id', 'recipients.username AS recipient_username']);
    }

    /**
     * El título recomendado, si su ficha sigue visible, con el voto de quien lee el mensaje.
     *
     * @return array<string, Closure>
     */
    private function itemFor(User $user): array
    {
        return ['item' => fn (BelongsTo $item) => $item->visible()->with('category')->withUserVote($user)];
    }

    /**
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    private function connectedPartner(User $user, string $partnerId): User
    {
        return $this->connectionService->connectedTo($user)->with(User::PUBLIC_CARD)->find($partnerId)
            ?? throw $this->notFound();
    }

    /**
     * Conversaciones abiertas del usuario con una persona conectada o que borró su cuenta.
     *
     * @return Builder<Conversation>
     */
    private function readableBy(User $user): Builder
    {
        $connected = $this->connectionService->connectedTo($user)
            ->whereRaw('users.id IN (conversations.user_a_id, conversations.user_b_id)');

        return Conversation::query()->open()->of($user)
            ->where(fn (Builder $query) => $query->whereNull('user_a_id')->orWhereNull('user_b_id')->orWhereExists($connected));
    }

    /**
     * Conversaciones que conserva el usuario de quien borró su cuenta.
     *
     * @return Builder<Conversation>
     */
    private function leftTo(User $user): Builder
    {
        return Conversation::query()->open()->of($user)
            ->where(fn (Builder $query) => $query->whereNull('user_a_id')->orWhereNull('user_b_id'));
    }

    /**
     * Personas conectadas con el usuario, unidas a su conversación abierta si la hay.
     *
     * @return Builder<User>
     */
    private function connectedWithConversation(User $user): Builder
    {
        return $this->connectionService->connectedTo($user)->leftJoin('conversations', fn (JoinClause $join) => $join
            ->whereRaw('conversations.user_a_id = LEAST(users.id, ?::uuid)', [$user->id])
            ->whereRaw('conversations.user_b_id = GREATEST(users.id, ?::uuid)', [$user->id])
            ->whereNull('conversations.closed_at'));
    }

    private function unread(User $user): QueryBuilder
    {
        return DB::table('messages')
            ->selectRaw('COUNT(*) AS unread_count')
            ->whereColumn('conversation_id', 'conversations.id')
            // null: quien borró su cuenta.
            ->whereRaw('sender_id IS DISTINCT FROM ?', [$user->id])
            ->whereRaw(
                'position > CASE WHEN conversations.user_a_id = ? THEN conversations.user_a_read_position ELSE conversations.user_b_read_position END',
                [$user->id],
            );
    }

    /**
     * @return ModelNotFoundException<Conversation>
     */
    private function notFound(): ModelNotFoundException
    {
        return (new ModelNotFoundException)->setModel(Conversation::class);
    }
}

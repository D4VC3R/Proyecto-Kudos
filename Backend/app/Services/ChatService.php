<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Item;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Chat privado entre personas conectadas. Todo empieza por comprobar la conexión, y sin ella el error es siempre el mismo:
 * no dice si la otra persona rompió, bloqueó, desactivó «Almas gemelas», está suspendida o borró su cuenta.
 */
class ChatService
{
    public function __construct(
        private readonly ConnectionService $connectionService,
        private readonly AffinityService $affinityService,
    ) {}

    /**
     * Personas conectadas con las que el usuario tiene mensajes, con el último y los que no ha leído.
     *
     * @return Builder<User>
     */
    public function conversationsOf(User $user): Builder
    {
        $lastMessage = DB::table('messages')
            ->select('body AS last_body', 'sender_id AS last_sender_id', 'created_at AS last_message_at')
            ->whereColumn('conversation_id', 'conversations.id')
            ->orderByDesc('position')
            ->limit(1);

        return $this->withConversation($user)
            ->joinLateral($lastMessage, 'last_message')
            ->addSelect('last_message.*')
            ->selectSub($this->unread($user), 'unread_count')
            ->withCasts(['last_message_at' => 'datetime'])
            ->orderByDesc('last_message_at')
            ->orderBy('conversations.id');
    }

    public function unreadCount(User $user): int
    {
        return (int) $this->withConversation($user)->joinLateral($this->unread($user), 'unread')->sum('unread.unread_count');
    }

    /**
     * La otra persona de la conversación.
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function partner(User $user, string $partnerId): User
    {
        return $this->connectionService->connectedTo($user)->with('profile:id,user_id,avatar,is_public')->find($partnerId)
            ?? throw $this->notFound();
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
        $partner = $this->partner($user, $partnerId);
        $matches = $this->affinityService->matchesWithMany($user, [$partner->id], config('affinity.soulmates.matches'));

        return Item::query()->whereKey($matches->flatten()->all())->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Página de mensajes en orden: los posteriores a $after, los anteriores a $before o los últimos. La conexión y los
     * mensajes van en la misma consulta porque el frontend pregunta cada pocos segundos.
     *
     * @return array{messages: Collection<int, Message>, has_more: bool}
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function messages(User $user, string $partnerId, ?int $before, ?int $after): array
    {
        $perPage = config('kudos.chat.messages_per_page');
        $page = DB::table('messages')
            ->whereColumn('conversation_id', 'conversations.id')
            ->when($before !== null, fn (QueryBuilder $query) => $query->where('position', '<', $before))
            ->when($after !== null, fn (QueryBuilder $query) => $query->where('position', '>', $after))
            ->orderBy('position', $after === null ? 'desc' : 'asc')
            ->limit($perPage + 1);

        // Sin conexión no hay filas; con conexión y sin mensajes hay una vacía.
        $rows = $this->withConversation($user, 'left')
            ->whereKey($partnerId)
            ->leftJoinLateral($page, 'page')
            ->select('page.*')
            ->toBase()
            ->get();

        if ($rows->isEmpty()) {
            throw $this->notFound();
        }

        $rows = $rows->whereNotNull('id')->sortBy('position', descending: $after === null);

        return [
            'messages' => Message::hydrate($rows->take($perPage)->sortBy('position')->values()->all()),
            'has_more' => $rows->count() > $perPage,
        ];
    }

    /**
     * Envía un mensaje. Repetir el envío con el mismo $clientId devuelve el que ya se guardó.
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function send(User $user, string $partnerId, string $clientId, #[SensitiveParameter] string $body): Message
    {
        $partner = $this->partner($user, $partnerId);

        return DB::transaction(function () use ($user, $partner, $clientId, $body) {
            try {
                [$user, $partner] = $this->connectionService->lockPair($user, $partner);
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
            ]);
        }, 3);
    }

    /**
     * Marca como leídos los mensajes hasta $position, incluido. Nunca retrocede.
     *
     * @throws ModelNotFoundException<Conversation> si no están conectadas.
     */
    public function markRead(User $user, string $partnerId, int $position): void
    {
        $pair = $this->connectionService->pair($user, $this->partner($user, $partnerId));
        $column = $pair['user_a_id'] === $user->id ? 'user_a_read_position' : 'user_b_read_position';

        Conversation::query()->open()->where($pair)
            ->update([$column => DB::raw("GREATEST({$column}, LEAST({$position}, last_position))")]);
    }

    /**
     * Borra un mensaje propio para las dos personas.
     *
     * @throws ModelNotFoundException si no están conectadas o el mensaje no es suyo.
     */
    public function delete(User $user, string $partnerId, string $messageId): void
    {
        $pair = $this->connectionService->pair($user, $this->partner($user, $partnerId));

        Conversation::query()->open()->where($pair)->firstOrFail()
            ->messages()->where('sender_id', $user->id)->findOrFail($messageId)
            ->delete();
    }

    /**
     * Mensajes enviados que siguen guardados, con su destinatario, para la exportación de los datos propios.
     *
     * @return Collection<int, Message>
     */
    public function sentBy(User $user): Collection
    {
        return Message::query()
            ->where('sender_id', $user->id)
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->join('users AS recipients', fn (JoinClause $join) => $join
                ->whereRaw('recipients.id = CASE WHEN user_a_id = sender_id THEN user_b_id ELSE user_a_id END'))
            ->orderBy('messages.created_at')
            ->orderBy('messages.conversation_id')
            ->orderBy('position')
            ->get(['messages.*', 'recipients.id AS recipient_id', 'recipients.username AS recipient_username']);
    }

    /**
     * Personas conectadas con el usuario, unidas a su conversación abierta.
     *
     * @return Builder<User>
     */
    private function withConversation(User $user, string $joinType = 'inner'): Builder
    {
        return $this->connectionService->connectedTo($user)->join('conversations', fn (JoinClause $join) => $join
            ->whereRaw('conversations.user_a_id = LEAST(users.id, ?::uuid)', [$user->id])
            ->whereRaw('conversations.user_b_id = GREATEST(users.id, ?::uuid)', [$user->id])
            ->whereNull('conversations.closed_at'), type: $joinType);
    }

    private function unread(User $user): QueryBuilder
    {
        return DB::table('messages')
            ->selectRaw('COUNT(*) AS unread_count')
            ->whereColumn('conversation_id', 'conversations.id')
            ->where('sender_id', '!=', $user->id)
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

<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\ListMessagesRequest;
use App\Http\Requests\Social\MarkMessagesReadRequest;
use App\Http\Requests\Social\SendMessageRequest;
use App\Http\Resources\Social\ChatPartnerResource;
use App\Http\Resources\Social\ConversationResource;
use App\Http\Resources\Social\MessageResource;
use App\Services\Social\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat privado entre conexiones. {partner} es el id de la otra persona o, si borró su cuenta, el de la conversación, que
 * entonces es de solo lectura. Llega como texto y no como User: con el modelo enlazado habría otro 404 y se sabría el motivo.
 */
class ConversationController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    /**
     * GET /api/conversations: conversaciones con mensajes, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse
    {
        $conversations = $this->chatService->conversationsOf($request->user())
            ->with(['userA.profile:id,user_id,avatar,is_public', 'userB.profile:id,user_id,avatar,is_public'])
            ->paginate(config('kudos.chat.conversations_per_page'));

        return $this->respondList(ConversationResource::collection($conversations->getCollection()), $this->paginationMeta($conversations));
    }

    /**
     * GET /api/conversations/unread-count: mensajes sin leer de todas las conversaciones.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->respondData(['unread_count' => $this->chatService->unreadCount($request->user())]);
    }

    /**
     * GET /api/conversations/{partner}/messages: los últimos mensajes, en orden. Con `before`, los anteriores a esa posición;
     * con `after`, solo los posteriores y sin `meta.partner`. Una conexión sin mensajes devuelve la lista vacía.
     */
    public function messages(ListMessagesRequest $request, string $partner): JsonResponse
    {
        $user = $request->user();
        $after = $request->has('after') ? $request->integer('after') : null;
        $before = $request->has('before') ? $request->integer('before') : null;
        $meta = $after === null ? ['partner' => new ChatPartnerResource($this->chatService->partner($user, $partner))] : [];
        $page = $this->chatService->messages($user, $partner, $before, $after);

        return $this->respondList(MessageResource::collection($page['messages']), [
            ...$meta,
            'conversation_id' => $page['conversation_id'],
            'has_more' => $page['has_more'],
        ]);
    }

    /**
     * GET /api/conversations/{partner}/matches: títulos que les gustan a las dos, para proponer cómo empezar a hablar.
     */
    public function matches(Request $request, string $partner): JsonResponse
    {
        return $this->respondData($this->chatService->matches($request->user(), $partner)->map->only('id', 'name')->all());
    }

    /**
     * POST /api/conversations/{partner}/messages: envía un mensaje o recomienda un título (201). Repetido con el mismo `client_id`, devuelve el ya guardado (200).
     */
    public function store(SendMessageRequest $request, string $partner): JsonResponse
    {
        $message = $this->chatService->send(
            $request->user(),
            $partner,
            $request->validated('client_id'),
            $request->validated('body') ?? '',
            $request->validated('item_id'),
        );

        return $this->respondMutation(
            'Mensaje enviado.',
            new MessageResource($message),
            status: $message->wasRecentlyCreated ? 201 : 200,
        );
    }

    /**
     * POST /api/conversations/{partner}/read: marca como leídos los mensajes hasta `position`, incluido. Idempotente.
     */
    public function read(MarkMessagesReadRequest $request, string $partner): JsonResponse
    {
        $this->chatService->markRead($request->user(), $partner, $request->integer('position'));

        return $this->respondMutation('Mensajes leídos.');
    }

    /**
     * DELETE /api/conversations/{partner}/messages/{message}: borra un mensaje propio para las dos personas.
     */
    public function destroy(Request $request, string $partner, string $message): JsonResponse
    {
        $this->chatService->delete($request->user(), $partner, $message);

        return $this->respondMutation('Mensaje eliminado.');
    }

    /**
     * DELETE /api/conversations/{conversation}: borra del todo la conversación que dejó quien borró su cuenta. Solo esas.
     */
    public function destroyConversation(Request $request, string $conversation): JsonResponse
    {
        $this->chatService->deleteConversation($request->user(), $conversation);

        return $this->respondMutation('Conversación borrada.');
    }
}

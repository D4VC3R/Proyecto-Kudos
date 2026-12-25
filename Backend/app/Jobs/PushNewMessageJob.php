<?php

namespace App\Jobs;

use App\Models\Message;
use App\Notifications\NewMessageNotification;
use App\Services\Social\ConnectionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Avisa de un mensaje a los dispositivos de quien lo recibe. Se ejecuta unos segundos después de enviarlo: si en ese rato lo
 * ha leído, tiene la conversación abierta. Con varios seguidos solo avisa el primero sin leer.
 */
class PushNewMessageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $messageId) {}

    public function handle(ConnectionService $connections): void
    {
        $message = Message::query()->with(['sender', 'conversation'])->find($this->messageId);

        // Se borró el mensaje o la cuenta de quien lo envió.
        if ($message?->sender === null) {
            return;
        }

        $conversation = $message->conversation;
        $recipient = $conversation->partnerOf($message->sender);

        // Sin conexión con efecto: rompieron, se bloquearon, una cuenta está suspendida o se borró.
        if ($conversation->closed_at !== null || ! $recipient->exists || ! $connections->areConnected($recipient, $message->sender)) {
            return;
        }

        $readPosition = $conversation->{$conversation->readColumnOf($recipient)};
        $alreadyNotified = $conversation->messages()
            ->where('sender_id', $message->sender_id)
            ->where('position', '>', $readPosition)
            ->where('position', '<', $message->position)
            ->where('created_at', '>', $message->created_at->subMinutes(config('kudos.push.message_quiet_minutes')))
            ->exists();

        if ($message->position > $readPosition && ! $alreadyNotified) {
            $recipient->notify(new NewMessageNotification($message->sender));
        }
    }
}

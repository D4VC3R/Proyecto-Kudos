<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\Account\PushSender;
use App\Services\Social\ConnectionService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Envía un aviso a un dispositivo. Cifrado porque nombra a otra persona y, si falla del todo, se queda en `failed_jobs`.
 */
class SendPushJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [30, 120, 600];

    /**
     * @param  array<string, string|null>  $payload
     * @param  string|null  $connectedUserId  Con quién tiene que seguir conectada la persona para que le llegue.
     */
    public function __construct(
        public readonly string $subscriptionId,
        public readonly array $payload,
        private readonly ?string $connectedUserId = null,
    ) {}

    public function handle(PushSender $sender, ConnectionService $connections): void
    {
        // Se dio de baja mientras el job esperaba.
        if (($subscription = PushSubscription::query()->find($this->subscriptionId)) === null) {
            return;
        }

        // Entre un reintento y el siguiente pasan minutos: han podido romper o bloquearse.
        if ($this->connectedUserId !== null
            && ! $connections->connectedTo($subscription->user)->whereKey($this->connectedUserId)->exists()) {
            return;
        }

        $report = $sender->send($subscription, $this->payload);

        if ($report->isSubscriptionExpired()) {
            $subscription->delete();
        } elseif (! $report->isSuccess()) {
            throw new RuntimeException("El servicio push ha rechazado el aviso: {$report->getReason()}");
        }
    }
}

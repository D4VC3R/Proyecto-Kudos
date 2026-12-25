<?php

namespace App\Services\Account;

use App\Models\PushSubscription;
use App\Support\LaravelHttpClient;
use Illuminate\Http\Client\ConnectionException;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

/**
 * Envía un aviso push a un dispositivo, cifrado y firmado con las claves VAPID del servidor.
 */
class PushSender
{
    /** Sin las dos claves las push no se ofrecen ni se envían, y todo lo demás funciona igual. */
    public static function isConfigured(): bool
    {
        return config('kudos.push.vapid.public_key') !== null && config('kudos.push.vapid.private_key') !== null;
    }

    /**
     * @param  array<string, string|null>  $payload
     *
     * @throws RuntimeException si no se puede conectar con el servicio push.
     */
    public function send(PushSubscription $subscription, array $payload): MessageSentReport
    {
        $webPush = new WebPush(
            ['VAPID' => [
                // Contacto para el servicio push: la dirección del sitio.
                'subject' => config('app.frontend_url'),
                'publicKey' => config('kudos.push.vapid.public_key'),
                'privateKey' => config('kudos.push.vapid.private_key'),
            ]],
            ['TTL' => config('kudos.push.ttl_seconds')],
            new LaravelHttpClient(config('kudos.push.timeout_seconds')),
        );

        try {
            return $webPush->sendOneNotification(
                new Subscription($subscription->endpoint, $subscription->p256dh, $subscription->auth, ContentEncoding::aes128gcm),
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            );
        } catch (ConnectionException) {
            // La original lleva la dirección del dispositivo, que no debe acabar en los logs.
            throw new RuntimeException('No se ha podido conectar con el servicio push.');
        }
    }
}

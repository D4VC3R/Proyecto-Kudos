<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\SubscribeToPushAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\DeletePushSubscriptionRequest;
use App\Http\Requests\Account\StorePushSubscriptionRequest;
use App\Services\Account\PushSender;
use Illuminate\Http\JsonResponse;

/**
 * Dispositivos en los que el usuario recibe avisos push. Qué avisos recibe se elige en PUT /api/profile.
 */
class PushSubscriptionController extends Controller
{
    /**
     * Clave pública con la que se suscribe el navegador. Null si el servidor no tiene claves: las push no se ofrecen.
     */
    public function show(): JsonResponse
    {
        return $this->respondData([
            'public_key' => PushSender::isConfigured() ? config('kudos.push.vapid.public_key') : null,
        ]);
    }

    /**
     * Da de alta el navegador, que deja de avisar a cualquier otra cuenta. Con el primero se activan los avisos que la
     * persona no haya desactivado antes.
     */
    public function store(StorePushSubscriptionRequest $request, SubscribeToPushAction $action): JsonResponse
    {
        if (! PushSender::isConfigured()) {
            return $this->respondError('not_found', 'Los avisos en el dispositivo no están disponibles.', status: 404);
        }

        $action->execute($request->user(), $request->validated());

        return $this->respondMutation('Avisos activados en este dispositivo.');
    }

    /**
     * Da de baja el navegador. Responde lo mismo si no estaba dado de alta.
     */
    public function destroy(DeletePushSubscriptionRequest $request): JsonResponse
    {
        $request->user()->pushSubscriptions()->where('endpoint', $request->validated('endpoint'))->delete();

        return $this->respondMutation('Avisos desactivados en este dispositivo.');
    }
}

<?php

namespace App\Support;

use Illuminate\Session\DatabaseSessionHandler as BaseHandler;
use Illuminate\Support\Facades\Auth;

/**
 * Sesiones en la tabla `sessions` que una petición a medias no puede volver a abrir después de cerrarlas.
 */
class DatabaseSessionHandler extends BaseHandler
{
    /**
     * Cada petición guarda al acabar la sesión que leyó al empezar. Si entretanto se cerró, su fila ya no existe,
     * pero otra petición con la misma cookie puede haberla creado de nuevo, anónima: sin comprobar el usuario, la
     * rezagada le devolvería el inicio de sesión.
     */
    protected function performUpdate($sessionId, $payload)
    {
        return $this->getQuery()
            ->where('id', $sessionId)
            ->when($payload['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
            ->update($payload);
    }

    /**
     * El usuario que hay en la sesión que se guarda. El de Laravel es el del guard por defecto, que puede no ser el
     * mismo y que, al preguntarle, entra con «Recordarme».
     */
    protected function userId()
    {
        return $this->container->make('session.store')->get(Auth::guard('web')->getName());
    }
}

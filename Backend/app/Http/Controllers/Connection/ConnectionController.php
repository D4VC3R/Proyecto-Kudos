<?php

namespace App\Http\Controllers\Connection;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConnectionResource;
use App\Models\User;
use App\Services\AffinityService;
use App\Services\ComparisonService;
use App\Services\ConnectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Conexiones entre personas afines. Ninguna respuesta dice si la otra persona ha pulsado «Conectar» ni por qué no se conecta.
 */
class ConnectionController extends Controller
{
    public function __construct(private readonly ConnectionService $connectionService) {}

    /**
     * GET /api/connections: las conexiones del usuario con su afinidad, de la más reciente a la más antigua.
     */
    public function index(Request $request, AffinityService $affinityService): JsonResponse
    {
        $user = $request->user();
        $connections = $this->connectionService->connectedTo($user)
            ->with('profile:id,user_id,avatar,is_public')
            ->orderByDesc('connected_at')
            ->orderBy('users.id')
            ->paginate(config('affinity.connections.per_page'));
        $affinities = $affinityService->withMany($user, $connections->modelKeys());

        return $this->respondList(
            $connections->getCollection()->map(
                fn (User $other) => new ConnectionResource($other, $affinities[$other->id]['percentage'] ?? null),
            ),
            $this->paginationMeta($connections),
        );
    }

    /**
     * POST /api/connections/{user}: «Conectar». Idempotente. Quien no tiene «Almas gemelas» activado recibe 403 `soulmates_disabled`.
     */
    public function store(Request $request, User $user): JsonResponse
    {
        return $this->connect($request->user(), $user);
    }

    /**
     * DELETE /api/connections/{user}: retira el interés o rompe la conexión. Idempotente, y no avisa a la otra persona.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        return $this->disconnect($request->user(), $user);
    }

    /**
     * POST /api/comparisons/{code}/connection: «Conectar» con quien invita. Va por el código porque la comparación no da su id.
     */
    public function storeFromComparison(Request $request, string $code, ComparisonService $comparisonService): JsonResponse
    {
        return $this->connect($request->user(), $comparisonService->inviter($code, $request->user()));
    }

    /**
     * DELETE /api/comparisons/{code}/connection: como destroy(), con quien invita.
     */
    public function destroyFromComparison(Request $request, string $code, ComparisonService $comparisonService): JsonResponse
    {
        return $this->disconnect($request->user(), $comparisonService->inviter($code, $request->user()));
    }

    private function connect(User $user, User $target): JsonResponse
    {
        if ($target->is($user)) {
            throw ValidationException::withMessages(['user' => 'No puedes conectar contigo.']);
        }

        if (! $user->profile->soulmates_enabled || $user->profile->ageGroup() === null) {
            return $this->respondError('soulmates_disabled', 'Activa «Almas gemelas» para conectar con otras personas.', status: 403);
        }

        $status = $this->connectionService->connect($user, $target);

        return $this->respondMutation(
            $status === ConnectionService::STATUS_CONNECTED
                ? 'Habéis conectado.'
                : 'Si también quiere conectar contigo, os avisaremos.',
            ['status' => $status],
        );
    }

    private function disconnect(User $user, User $target): JsonResponse
    {
        $this->connectionService->disconnect($user, $target);

        return $this->respondMutation('Ya no quieres conectar con esta persona.');
    }
}

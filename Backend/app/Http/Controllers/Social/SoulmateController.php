<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\ListSoulmatesRequest;
use App\Http\Resources\Social\SoulmateResource;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\ConnectionService;
use App\Services\Social\SoulmateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Almas gemelas»: personas con gustos parecidos. Solo las ve quien también lo ha activado.
 */
class SoulmateController extends Controller
{
    public function __construct(
        private readonly SoulmateService $soulmateService,
        private readonly ConnectionService $connectionService,
    ) {}

    /**
     * GET /api/soulmates: personas afines, paginadas. Sin haberlo activado, 403 `soulmates_disabled`.
     * `meta.missing_votes` son los títulos que faltan por valorar para poder tener personas afines.
     */
    public function index(ListSoulmatesRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->profile->soulmates_enabled || $user->profile->ageGroup() === null) {
            return $this->respondError('soulmates_disabled', 'Activa «Almas gemelas» para ver a otras personas.', status: 403);
        }

        $soulmates = $this->soulmateService->paginate(
            $user,
            $request->validated('category'),
            (int) $request->validated('page', 1),
        );
        $rated = $user->votes()->where('type', Vote::TYPE_VOTE)->count();

        return $this->respondList(SoulmateResource::collection($soulmates->items()), [
            ...$this->paginationMeta($soulmates),
            'missing_votes' => max(0, config('affinity.min_common') - $rated),
        ]);
    }

    /**
     * POST /api/soulmates/{user}/dismiss: «No me interesa». También retira el interés en conectar. La respuesta es la misma
     * con cualquier cuenta: no dice si esa persona lo tiene activado ni si hay un bloqueo.
     */
    public function dismiss(Request $request, User $user): JsonResponse
    {
        $this->soulmateService->dismiss($request->user(), $user);
        $this->connectionService->disconnect($request->user(), $user);

        return $this->respondMutation('No volverás a ver a esta persona en «Almas gemelas».');
    }
}

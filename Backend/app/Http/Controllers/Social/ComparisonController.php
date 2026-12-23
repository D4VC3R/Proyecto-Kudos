<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Http\Resources\Social\ComparisonResource;
use App\Models\Vote;
use App\Services\Social\ComparisonService;
use App\Services\Social\ConnectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

/**
 * «Compara tus gustos»: el enlace propio y lo que ve quien lo abre.
 */
class ComparisonController extends Controller
{
    public function __construct(
        private readonly ComparisonService $comparisonService,
        private readonly ConnectionService $connectionService,
    ) {}

    /**
     * GET /api/comparisons/{code}: público. Sin sesión, o si el enlace es propio, `comparison` es null.
     */
    public function show(Request $request, string $code): JsonResponse
    {
        $viewer = $request->user();
        $inviter = $this->comparisonService->inviter($code, $viewer);

        $inviter->load('profile')->loadCount(['votes as rated_count' => fn ($votes) => $votes->where('type', Vote::TYPE_VOTE)]);

        $isOwner = $inviter->is($viewer);
        $comparison = null;

        if ($viewer !== null && ! $isOwner) {
            $comparison = [
                ...$this->comparisonService->compare($viewer, $inviter),
                'connection_status' => $this->connectionService->status($viewer, $inviter),
            ];
            // Después de responder: si el recuento falla, la comparación se ve igual.
            defer(fn () => $this->comparisonService->recordUse($viewer, $inviter));
        }

        return $this->respondData(new ComparisonResource($inviter, $isOwner, $comparison));
    }

    /**
     * GET /api/profile/comparison-link: código del enlace propio, o null si no hay.
     */
    public function link(Request $request): JsonResponse
    {
        return $this->respondData(['code' => $request->user()->comparison_code]);
    }

    /**
     * POST /api/profile/comparison-link: crea el enlace. Si ya había uno, deja de valer.
     */
    public function createLink(Request $request): JsonResponse
    {
        return $this->respondMutation('Enlace creado.', ['code' => $request->user()->issueComparisonCode()], status: 201);
    }

    /**
     * DELETE /api/profile/comparison-link: anula el enlace.
     */
    public function revokeLink(Request $request): JsonResponse
    {
        $request->user()->forceFill(['comparison_code' => null])->save();

        return $this->respondMutation('Enlace anulado.');
    }
}

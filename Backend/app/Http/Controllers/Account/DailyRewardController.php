<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\KudosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DailyRewardController extends Controller
{
    public function claim(Request $request, KudosService $kudosService): JsonResponse
    {
        $user = $request->user();
        $reward = $kudosService->processDailyLogin($user);
        $awarded = $reward['awarded'];

        return $this->respondData(
            data: [
                'status' => $awarded ? 'claimed' : 'already_claimed',
                'kudos' => $user->fresh()->total_kudos,
                'streak' => $reward['streak'],
            ],
            meta: [
                'message' => $awarded ? '¡Recompensa diaria conseguida!' : 'Ya has reclamado la recompensa de hoy.',
                'server_date' => $reward['server_date'],
                'is_new_record' => $reward['is_new_record'],
                'is_critical' => $reward['is_critical'],
                ...($awarded ? [
                    'kudos_awarded' => $reward['kudos_awarded'],
                    'base_kudos' => $reward['base_kudos'],
                    'multiplier' => $reward['multiplier'],
                ] : []),
            ],
        );
    }
}

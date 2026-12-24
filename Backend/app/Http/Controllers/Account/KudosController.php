<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ListKudosRequest;
use App\Http\Resources\Account\KudosTransactionResource;
use App\Services\Account\KudosHistoryService;
use App\Services\Account\KudosRewardsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KudosController extends Controller
{
    /**
     * GET /api/profile/kudos: los movimientos propios, del más reciente al más antiguo.
     */
    public function index(ListKudosRequest $request, KudosHistoryService $history): JsonResponse
    {
        $transactions = $history->paginateFor($request->user());

        return $this->respondList(
            KudosTransactionResource::collection($transactions->getCollection()),
            $this->paginationMeta($transactions),
        );
    }

    /**
     * GET /api/profile/kudos/rewards: todo lo que da kudos, con lo que ya ha gastado la persona, y su siguiente hito.
     */
    public function rewards(Request $request, KudosRewardsService $rewards): JsonResponse
    {
        return $this->respondData([
            'rewards' => $rewards->forUser($request->user()),
            'next_milestone' => $rewards->nextMilestone($request->user()),
        ]);
    }
}

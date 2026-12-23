<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ReviewProposalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminProposalsRequest;
use App\Http\Requests\Admin\ReviewProposalRequest;
use App\Http\Resources\Items\ProposalDetailResource;
use App\Http\Resources\Items\ProposalListResource;
use App\Models\Proposal;
use Illuminate\Http\JsonResponse;

class AdminProposalController extends Controller
{
    public function index(ListAdminProposalsRequest $request): JsonResponse
    {
        $proposals = Proposal::with(['creator:id,username', 'category:id,name,slug', 'reviewer:id,username'])
            ->adminApplyFilters($request->validated())
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return $this->respondList(ProposalListResource::collection($proposals), $this->paginationMeta($proposals));
    }

    public function review(ReviewProposalRequest $request, Proposal $proposal, ReviewProposalAction $action): JsonResponse
    {
        $reviewed = $action->execute($proposal, $request->user(), $request->validated('status'), $request->validated('admin_notes'));

        return $this->respondMutation('Propuesta revisada correctamente.', new ProposalDetailResource($reviewed));
    }
}

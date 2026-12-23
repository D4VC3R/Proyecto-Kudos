<?php

namespace App\Http\Controllers\Items;

use App\Actions\Items\CreateProposalAction;
use App\Actions\Items\ReviewProposalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminProposalsRequest;
use App\Http\Requests\Admin\ReviewProposalRequest;
use App\Http\Requests\Items\DeleteProposalRequest;
use App\Http\Requests\Items\ListPendingProposalsRequest;
use App\Http\Requests\Items\ShowProposalRequest;
use App\Http\Requests\Items\StoreProposalRequest;
use App\Http\Requests\Items\UpdateProposalRequest;
use App\Http\Resources\Items\ProposalDetailResource;
use App\Http\Resources\Items\ProposalListResource;
use App\Models\Proposal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProposalController extends Controller
{
    public function store(StoreProposalRequest $request, CreateProposalAction $action): JsonResponse
    {
        $result = $action->execute($request->user(), $request->validated());

        return $this->respondMutation(
            'Propuesta creada correctamente.',
            new ProposalDetailResource($result->proposal),
            meta: $result->imagesFailed ? ['images_failed' => true] : [],
            status: 201,
        );
    }

    public function myProposals(Request $request): JsonResponse
    {
        $proposals = Proposal::with(['category:id,name,slug', 'reviewer:id,username'])
            ->where('creator_id', $request->user()->id)
            ->latest()
            ->get();

        return $this->respondList(
            data: ProposalListResource::collection($proposals),
            meta: [
                'total' => $proposals->count(),
                'pending' => $proposals->where('status', Proposal::STATUS_PENDING)->count(),
                'accepted' => $proposals->where('status', Proposal::STATUS_ACCEPTED)->count(),
                'rejected' => $proposals->where('status', Proposal::STATUS_REJECTED)->count(),
                'changes_requested' => $proposals->where('status', Proposal::STATUS_CHANGES_REQUESTED)->count(),
            ],
        );
    }

    public function show(ShowProposalRequest $request, Proposal $proposal): JsonResponse
    {
        return $this->respondData(
            new ProposalDetailResource($proposal->load(['creator:id,username', 'category:id,name,slug', 'reviewer:id,username']))
        );
    }

    public function update(UpdateProposalRequest $request, Proposal $proposal): JsonResponse
    {
        $proposal->update(array_merge($request->validated(), [
            'status' => Proposal::STATUS_PENDING,
        ]));

        return $this->respondMutation('Propuesta actualizada y reenviada a revisión.', new ProposalDetailResource($proposal->fresh()));
    }

    public function destroy(DeleteProposalRequest $request, Proposal $proposal): JsonResponse
    {
        $proposal->delete();

        return $this->respondMutation('Propuesta eliminada correctamente.');
    }

    public function pending(ListPendingProposalsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 15);

        $pending = Proposal::with(['creator:id,username', 'category:id,name,slug'])
            ->where('status', Proposal::STATUS_PENDING)
            ->latest()
            ->paginate($perPage);

        return $this->respondList(
            data: ProposalListResource::collection($pending),
            meta: [
                ...$this->paginationMeta($pending),
            ],
        );
    }

    public function adminIndex(ListAdminProposalsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $filters = [
            'status' => $validated['status'] ?? null,
            'creator_id' => $validated['creator_id'] ?? null,
            'reviewed_by' => $validated['reviewed_by'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'search' => $validated['search'] ?? null,
        ];

        $perPage = (int) ($validated['per_page'] ?? 15);
        $proposals = Proposal::with(['creator:id,username', 'category:id,name,slug', 'reviewer:id,username'])
            ->adminApplyFilters($filters)
            ->latest()
            ->paginate(min(max($perPage, 1), 100));

        return $this->respondList(
            data: ProposalListResource::collection($proposals),
            meta: [
                ...$this->paginationMeta($proposals),
            ],
        );
    }

    public function review(ReviewProposalRequest $request, Proposal $proposal, ReviewProposalAction $action): JsonResponse
    {
        $admin = $request->user();
        $validated = $request->validated();

        $updated = $action->execute(
            $proposal,
            $admin,
            $validated['status'],
            $validated['admin_notes'] ?? null
        );

        return $this->respondMutation('Propuesta revisada correctamente.', new ProposalDetailResource($updated));
    }
}

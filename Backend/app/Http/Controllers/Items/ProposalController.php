<?php

namespace App\Http\Controllers\Items;

use App\Actions\Items\CreateProposalAction;
use App\Http\Controllers\Controller;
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

    public function show(Proposal $proposal): JsonResponse
    {
        return $this->respondData(
            new ProposalDetailResource($proposal->load(['creator:id,username', 'category:id,name,slug', 'reviewer:id,username']))
        );
    }

    public function update(UpdateProposalRequest $request, Proposal $proposal): JsonResponse
    {
        $proposal->update([...$request->validated(), 'status' => Proposal::STATUS_PENDING]);

        return $this->respondMutation('Propuesta actualizada y reenviada a revisión.', new ProposalDetailResource($proposal->fresh()));
    }

    public function destroy(Proposal $proposal): JsonResponse
    {
        $proposal->delete();

        return $this->respondMutation('Propuesta eliminada correctamente.');
    }
}

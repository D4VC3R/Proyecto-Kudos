<?php

namespace App\Http\Controllers\Votes;

use App\Actions\Votes\ChangeVoteAction;
use App\Actions\Votes\DeleteVoteAction;
use App\Actions\Votes\EmitVoteAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Votes\ListMyVotesRequest;
use App\Http\Requests\Votes\StoreVoteRequest;
use App\Http\Requests\Votes\UpdateVoteRequest;
use App\Http\Resources\Votes\VoteResource;
use App\Models\Vote;
use Illuminate\Http\JsonResponse;

class VoteController extends Controller
{
    public function __construct(
        protected EmitVoteAction $emitVoteAction,
        protected ChangeVoteAction $changeVoteAction,
        protected DeleteVoteAction $deleteVoteAction,
    ) {}

    public function myVotes(ListMyVotesRequest $request): JsonResponse
    {
        $search = $request->validated('search');

        $votes = Vote::query()
            ->where('user_id', $request->user()->id)
            ->with(['item:id,name,images,category_id,status,released_at', 'item.category:id,name,slug'])
            ->applyFilters($request->validated())
            ->when(
                $request->boolean('random'),
                // Cada petición baraja de nuevo: sirve para sacar una muestra de la primera página, no para paginar
                fn ($query) => $query->inRandomOrder(),
                fn ($query) => $query->when(
                    $search !== null,
                    fn ($votes) => $votes->orderByItemExactness($search),
                    // Desempate estable: created_at tiene precisión de segundos y la paginación no debe repetir ni saltar filas
                    fn ($votes) => $votes->latest()->orderByDesc('id'),
                ),
            )
            ->paginate($request->integer('per_page', 15));

        return $this->respondList(VoteResource::collection($votes), $this->paginationMeta($votes));
    }

    public function store(StoreVoteRequest $request): JsonResponse
    {
        $user = $request->user();

        $result = $this->emitVoteAction->execute($user, $request->validated());

        $vote = $result->vote;
        $wasExisting = $result->wasExisting;

        return $this->respondMutation(
            message: $wasExisting
                ? 'La interacción ya estaba registrada para este item.'
                : match ($vote->type) {
                    Vote::TYPE_VOTE => 'Voto registrado correctamente.',
                    Vote::TYPE_WANT => 'Ítem añadido a tu wishlist.',
                    default => 'Item pasado correctamente.', // not_interested
                },
            data: new VoteResource($vote->load('item')),
            meta: [
                ...$this->kudosMeta($user, $result->rewards),
                'vote_type' => $vote->type,
                'was_existing' => $wasExisting,
                'idempotent_hit' => $wasExisting,
                'reason' => $wasExisting
                    ? match ($vote->type) {
                        Vote::TYPE_VOTE => 'already_voted',
                        Vote::TYPE_WANT => 'already_wanted',
                        default => 'already_skipped', // not_interested: se mantiene el valor heredado (R7)
                    }
                    : null,
            ],
            status: $wasExisting ? 200 : 201,
        );
    }

    public function update(UpdateVoteRequest $request, Vote $vote): JsonResponse
    {
        // Antes de la acción, que cambia el modelo: valorar un want o un not_interested no es actualizar un voto
        $wasRated = in_array($vote->type, Vote::RATED_TYPES, true);

        $result = $this->changeVoteAction->execute($vote, $request->validated());

        return $this->respondMutation(
            message: match ($result->vote->type) {
                Vote::TYPE_VOTE => $wasRated ? 'Voto actualizado correctamente.' : 'Voto registrado correctamente.',
                Vote::TYPE_WANT => 'Ítem añadido a tu wishlist.',
                default => 'Ítem marcado como "no me interesa".',
            },
            data: new VoteResource($result->vote->load('item')),
            meta: [
                ...$this->kudosMeta($request->user(), $result->rewards),
                'vote_type' => $result->vote->type,
            ],
        );
    }

    public function destroy(Vote $vote): JsonResponse
    {
        $this->deleteVoteAction->execute($vote);

        return $this->respondMutation('Voto eliminado correctamente.');
    }
}

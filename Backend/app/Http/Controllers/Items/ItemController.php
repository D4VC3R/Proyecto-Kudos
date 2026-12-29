<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListItemsRequest;
use App\Http\Resources\Items\CircleRatingsResource;
use App\Http\Resources\Items\ItemDetailResource;
use App\Http\Resources\Items\ItemListResource;
use App\Http\Resources\Items\ItemRelationsResource;
use App\Http\Resources\Items\PersonListResource;
use App\Models\Item;
use App\Models\Person;
use App\Services\Items\CircleRatingsService;
use App\Services\Items\ItemRelationsService;
use App\Services\Items\PeopleSearchService;
use App\Services\Items\SimilarItemsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    public function index(ListItemsRequest $request, PeopleSearchService $peopleSearch): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $people = isset($validated['search']) ? $peopleSearch->search($validated['search']) : null;
        $credits = $people?->flatMap->credits;

        $filters = [
            'category_id' => $validated['category_id'] ?? null,
            'category_slug' => $validated['category_slug'] ?? null,
            'search' => $validated['search'] ?? null,
            'search_credits' => $credits,
            'attributes' => $request->attributeFilters(),
            'watch_providers' => $validated['watch_providers'] ?? [],
            'discoverable' => (bool) ($validated['discoverable'] ?? false),
            'min_score' => $validated['min_score'] ?? null,
            'year_from' => $validated['year_from'] ?? null,
            'year_to' => $validated['year_to'] ?? null,
            'runtime_min' => $validated['runtime_min'] ?? null,
            'runtime_max' => $validated['runtime_max'] ?? null,
            'exclude_voted_by' => (($validated['sort_by'] ?? '') === 'random' || ($validated['unrated'] ?? false)) ? $user?->id : null,
        ];

        $items = Item::query()
            ->visible()
            ->with(['category', 'creator:id,username'])
            ->withUserVote($user)
            ->applyFilters($filters)
            ->when(
                isset($validated['search']) && ! isset($validated['sort_by']),
                fn ($query) => $query->orderByExactness($validated['search'], $credits),
                fn ($query) => $query->applySorting($validated['sort_by'] ?? 'vote_avg', $validated['sort_order'] ?? 'desc'),
            )
            ->simplePaginate((int) ($validated['per_page'] ?? 15));

        // Si alguien tiene varios papeles en un ítem, vienen en orden: dirección, creación y reparto.
        $creditsByItem = $credits?->unique('item_id')->keyBy('item_id');
        $items->each(fn (Item $item) => $creditsByItem?->has($item->id) && $item->setRelation('searchedCredit', $creditsByItem[$item->id]));

        return $this->respondList(
            data: ItemListResource::collection($items),
            meta: [
                'current_page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'has_more' => $items->hasMorePages(),
                ...($people === null ? [] : [
                    'people' => PersonListResource::collection($people->intersect(Person::query()->withProfile()->findMany($people->modelKeys()))),
                ]),
            ],
            links: [
                'first' => $items->url(1),
                'prev' => $items->previousPageUrl(),
                'next' => $items->nextPageUrl(),
            ],
        );
    }

    public function show(Request $request, Item $item): JsonResponse
    {
        $item->load(['category', 'creator.profile:id,user_id,is_public', 'credits' => fn ($q) => $q->forItemDetail()]);

        if ($user = $request->user()) {
            $item->load(['userVote' => fn ($q) => $q->where('user_id', $user->id)]);
        }

        return $this->respondData(new ItemDetailResource($item));
    }

    /**
     * GET /api/items/{item}/similar: hasta discovery.similar.limit ítems de la misma categoría por similitud de contenido.
     * Con sesión, cada ítem lleva user_vote.
     */
    public function similar(Request $request, Item $item, SimilarItemsService $similarItems): JsonResponse
    {
        $items = $similarItems->similarTo($item, $request->user());

        return $this->respondData(ItemListResource::collection($items));
    }

    /**
     * GET /api/items/{item}/relations: ítems relacionados según Wikidata, por grupos. Con sesión, cada ítem lleva user_vote.
     */
    public function relations(Request $request, Item $item, ItemRelationsService $relations): JsonResponse
    {
        return $this->respondData(new ItemRelationsResource($relations->for($item, $request->user())));
    }

    /**
     * GET /api/items/{item}/circle-ratings: «Qué opinan los tuyos». Va aparte de show() para no retrasar la ficha ni meter
     * datos de cada usuario en su caché pública.
     */
    public function circleRatings(Request $request, Item $item, CircleRatingsService $circleRatings): JsonResponse
    {
        return $this->respondData(new CircleRatingsResource($circleRatings->for($request->user(), $item)));
    }
}

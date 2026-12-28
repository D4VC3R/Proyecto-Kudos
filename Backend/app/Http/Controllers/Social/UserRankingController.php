<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\ListUserRankingRequest;
use App\Http\Resources\Social\UserCuriosityResource;
use App\Http\Resources\Social\UserRankingDataResource;
use App\Services\Social\UserBlockService;
use App\Services\Social\UserCuriositiesService;
use App\Services\Social\UserRankingService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserRankingController extends Controller
{
    private const PER_PAGE = 10;

    public function index(ListUserRankingRequest $request, UserRankingService $ranking, UserBlockService $userBlockService): JsonResponse
    {
        $user = $request->user();
        $page = $request->integer('page', 1);
        $topPaginator = $ranking->paginate(self::PER_PAGE, $page);

        $myRank = $user ? $ranking->rankOf($user) : null;
        $myPage = $user ? (int) ceil($myRank / self::PER_PAGE) : null;
        $myPagePaginator = match ($myPage) {
            null => null,
            $page => $topPaginator,
            default => $ranking->paginate(self::PER_PAGE, $myPage),
        };

        return $this->respondList(
            data: new UserRankingDataResource([
                'top_paginator' => $topPaginator,
                'my_page_paginator' => $myPagePaginator,
                'blocked_ids' => $user ? $userBlockService->blockedIds($user)->pluck('user_id')->all() : [],
            ]),
            meta: [
                'top_pagination' => $this->paginationMeta($topPaginator),
                'my_position' => $user ? [
                    'user_id' => $user->id,
                    'rank' => $myRank,
                    'page' => $myPage,
                    'total_kudos' => $user->total_kudos,
                    'kudos_to_next' => $ranking->kudosToNext($user),
                ] : null,
                'my_page_pagination' => $myPagePaginator ? $this->paginationMeta($myPagePaginator) : null,
            ],
            links: [
                'top_page' => $this->pageLinks($topPaginator),
                'my_page' => $myPagePaginator ? $this->pageLinks($myPagePaginator) : null,
            ],
        );
    }

    public function curiosities(Request $request, UserCuriositiesService $curiosities, UserBlockService $userBlockService): JsonResponse
    {
        $user = $request->user();
        $blockedIds = $user ? $userBlockService->blockedIds($user)->pluck('user_id') : collect();

        // Se omite entera, como si no hubiera datos: aquí todos los perfiles son públicos y uno sin enlace delataría el bloqueo.
        return $this->respondData(UserCuriosityResource::collection(
            $curiosities->all()->reject(fn (array $curiosity) => $blockedIds->contains($curiosity['user']->id))->values()
        ));
    }

    private function pageLinks(LengthAwarePaginator $paginator): array
    {
        return [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];
    }
}

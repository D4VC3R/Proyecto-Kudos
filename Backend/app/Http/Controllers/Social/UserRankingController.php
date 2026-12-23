<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\ListUserRankingRequest;
use App\Http\Resources\Social\UserRankingDataResource;
use App\Services\Social\UserBlockService;
use App\Services\Social\UserRankingService;
use Illuminate\Http\JsonResponse;

class UserRankingController extends Controller
{
    public function index(ListUserRankingRequest $request, UserRankingService $ranking, UserBlockService $userBlockService): JsonResponse
    {
        $authenticatedUser = $request->user();

        $page = max(1, (int) ($request->validated()['page'] ?? 1));
        $perPage = 10;

        $topPaginator = $ranking->paginate($perPage, $page);
        $topPaginator->getCollection()->load('profile:id,user_id,avatar,is_public');

        // Preparar los datos del usuario autenticado (si existe)
        $myRank = null;
        $myPage = null;
        $myPagePaginator = null;

        if ($authenticatedUser) {
            $myRank = $ranking->rankOf($authenticatedUser);
            $myPage = (int) ceil($myRank / $perPage);
            $myPagePaginator = $ranking->paginate($perPage, $myPage);
            $myPagePaginator->getCollection()->load('profile:id,user_id,avatar,is_public');
        }

        return $this->respondList(
            data: new UserRankingDataResource([
                'top_paginator' => $topPaginator,
                'my_page_paginator' => $myPagePaginator,
                'blocked_ids' => $authenticatedUser ? $userBlockService->blockedIds($authenticatedUser)->pluck('user_id')->all() : [],
            ]),

            meta: [
                'top_pagination' => $this->paginationMeta($topPaginator),
                'my_position' => $authenticatedUser ? [
                    'user_id' => $authenticatedUser->id,
                    'rank' => $myRank,
                    'page' => $myPage,
                    'total_kudos' => $authenticatedUser->total_kudos,
                ] : null,
                'my_page_pagination' => $myPagePaginator ? $this->paginationMeta($myPagePaginator) : null,
            ],

            // Enlaces extraídos en línea
            links: [
                'top_page' => [
                    'first' => $topPaginator->url(1),
                    'last' => $topPaginator->url($topPaginator->lastPage()),
                    'prev' => $topPaginator->previousPageUrl(),
                    'next' => $topPaginator->nextPageUrl(),
                ],
                'my_page' => $myPagePaginator ? [
                    'first' => $myPagePaginator->url(1),
                    'last' => $myPagePaginator->url($myPagePaginator->lastPage()),
                    'prev' => $myPagePaginator->previousPageUrl(),
                    'next' => $myPagePaginator->nextPageUrl(),
                ] : null,
            ],
        );
    }
}

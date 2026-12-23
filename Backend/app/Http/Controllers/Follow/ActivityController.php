<?php

namespace App\Http\Controllers\Follow;

use App\Http\Controllers\Controller;
use App\Http\Requests\Follows\ActivityRequest;
use App\Http\Resources\ActivityEntryResource;
use App\Http\Resources\ChatPartnerResource;
use App\Services\ActivityService;
use App\Services\FollowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Página «Siguiendo».
 */
class ActivityController extends Controller
{
    /**
     * GET /api/activity: lo que hacen las personas que sigue el usuario, con paginación por cursor (`meta.next_cursor`).
     */
    public function index(ActivityRequest $request, ActivityService $activityService): JsonResponse
    {
        $page = $activityService->paginateFor($request->user());

        return $this->respondList(ActivityEntryResource::collection($page->getCollection()), [
            'per_page' => $page->perPage(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * GET /api/activity/suggestions: perfiles públicos afines que el usuario aún no sigue.
     */
    public function suggestions(Request $request, FollowService $followService): JsonResponse
    {
        return $this->respondData(ChatPartnerResource::collection($followService->suggestionsFor($request->user())));
    }
}

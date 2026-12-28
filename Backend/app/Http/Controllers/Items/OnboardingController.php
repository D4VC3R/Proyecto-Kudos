<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\OnboardingItemsRequest;
use App\Http\Resources\Items\OnboardingItemResource;
use App\Models\User;
use App\Services\Items\OnboardingItemsService;
use App\Services\Social\UserBlockService;
use Illuminate\Http\JsonResponse;

/**
 * Endpoints del onboarding de un usuario nuevo.
 */
class OnboardingController extends Controller
{
    public function __construct(
        private readonly OnboardingItemsService $onboardingItemsService,
        private readonly UserBlockService $userBlockService,
    ) {}

    /**
     * GET /api/onboarding/items?categories=a,b: hasta discovery.onboarding_items ítems populares repartidos entre esas categorías.
     * Con ?comparison_code=…, van primero los que ha valorado quien invita; si el enlace ya no vale o hay un bloqueo entre los dos, se ignora.
     */
    public function items(OnboardingItemsRequest $request): JsonResponse
    {
        $user = $request->user();
        $categories = $request->validated('categories');
        $inviter = User::findByComparisonCode($request->validated('comparison_code') ?? '');

        $items = $inviter === null || $this->userBlockService->isBlocked($user, $inviter)
            ? $this->onboardingItemsService->popularItems($user, $categories)
            : $this->onboardingItemsService->invitedItems($user, $inviter, $categories);

        return $this->respondData(OnboardingItemResource::collection($items));
    }
}

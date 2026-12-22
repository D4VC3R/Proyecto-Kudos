<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\OnboardingItemsRequest;
use App\Http\Resources\ItemListResource;
use App\Models\User;
use App\Services\OnboardingItemsService;
use Illuminate\Http\JsonResponse;

/**
 * Endpoints del onboarding de un usuario nuevo.
 */
class OnboardingController extends Controller
{
    public function __construct(private readonly OnboardingItemsService $onboardingItemsService) {}

    /**
     * GET /api/onboarding/items?categories=a,b: hasta discovery.onboarding_items ítems populares repartidos entre esas categorías.
     * Con ?comparison_code=…, van primero los que ha valorado quien invita; si el enlace ya no vale, se ignora.
     */
    public function items(OnboardingItemsRequest $request): JsonResponse
    {
        $user = $request->user();
        $categories = $request->validated('categories');
        $inviter = User::findByComparisonCode($request->validated('comparison_code') ?? '');

        $items = $inviter === null
            ? $this->onboardingItemsService->popularItems($user, $categories)
            : $this->onboardingItemsService->invitedItems($user, $inviter, $categories);

        return $this->respondData(ItemListResource::collection($items));
    }
}

<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Http\Resources\Social\PublicProfileResource;
use App\Models\User;
use App\Services\Account\CulturalDnaService;
use App\Services\Social\FollowService;
use App\Services\Social\PublicProfileService;
use App\Services\Social\UserBlockService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Perfil público. GET /api/users/{username}: público. Un perfil sin `is_public` da 404 a todos, también a
 * los admin, salvo a su dueño, que lo ve (con `is_owner = true`). No se distingue de un nombre que no existe.
 */
class PublicProfileController extends Controller
{
    public function __construct(
        protected PublicProfileService $publicProfileService,
        protected CulturalDnaService $culturalDnaService,
        protected UserBlockService $userBlockService,
        protected FollowService $followService,
    ) {}

    public function show(Request $request, string $username): JsonResponse
    {
        $viewer = $request->user();
        $user = User::query()
            ->where('username', mb_strtolower($username))
            ->with(['profile', 'badges' => fn ($query) => $query->latest('earned_at')->orderBy('badge')])
            ->first();
        $isOwner = $user !== null && $user->is($viewer);

        // Privado, bloqueado (en cualquiera de los dos sentidos) o inexistente: el mismo 404.
        if ($user === null || (! $isOwner && (! $user->hasPublicProfile() || $this->userBlockService->isBlocked($viewer, $user)))) {
            throw (new ModelNotFoundException)->setModel(User::class, [$username]);
        }

        return $this->respondData(new PublicProfileResource(
            $user,
            $this->publicProfileService->topByCategory($user, $viewer),
            $this->publicProfileService->publicLists($user),
            $this->publicProfileService->recentReviews($user),
            $user->profile?->show_dna ? $this->culturalDnaService->forUser($user, $viewer) : null,
            $isOwner,
            $this->followService->followersOf($user)->count(),
            $viewer !== null && $viewer->following()->whereKey($user->id)->exists(),
            $viewer !== null && $this->followService->canFollow($viewer, $user),
        ));
    }
}

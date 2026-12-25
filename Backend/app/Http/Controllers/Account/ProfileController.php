<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\DeleteAccountAction;
use App\Actions\Account\UpdateProfileAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\DeleteAccountRequest;
use App\Http\Requests\Account\GenerateRecoveryCodeRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\Account\AccountExportResource;
use App\Http\Resources\Account\MinimalProfileResource;
use App\Http\Resources\Account\OwnCulturalDnaResource;
use App\Http\Resources\Account\ProfileResource;
use App\Http\Resources\Account\UserStatisticsResource;
use App\Services\Account\CulturalDnaService;
use App\Services\Account\UserStatisticsService;
use App\Services\Social\ChatService;
use App\Services\Social\ConnectionService;
use App\Services\Social\UserRankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * Devuelve el perfil del usuario autenticado.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->respondData(new ProfileResource($user->profile->setRelation('user', $user)));
    }

    public function minimal(Request $request, UserRankingService $ranking): JsonResponse
    {
        $user = $request->user();
        $user->load('profile:id,user_id,avatar');

        return $this->respondData(new MinimalProfileResource($user, $ranking->rankOf($user)));
    }

    public function statistics(Request $request, UserStatisticsService $statistics): JsonResponse
    {
        return $this->respondData(new UserStatisticsResource($statistics->forUser($request->user())));
    }

    public function dna(Request $request, CulturalDnaService $dna): JsonResponse
    {
        return $this->respondData(new OwnCulturalDnaResource($dna->forUser($request->user(), $request->user())));
    }

    public function update(UpdateProfileRequest $request, UpdateProfileAction $action): JsonResponse
    {
        ['profile' => $profile, 'rewards' => $rewards] = $action->execute($request->user(), $request->validated());

        return $this->respondMutation(
            'Perfil actualizado correctamente.',
            new ProfileResource($profile),
            meta: $this->kudosMeta($request->user(), $rewards),
        );
    }

    /**
     * Exporta en JSON los datos del usuario (RGPD: acceso y portabilidad).
     * Incluye lo borrado con borrado suave que aún se guarda y los ítems borrados que aparecen en sus datos.
     */
    public function export(Request $request, ConnectionService $connections, ChatService $chatService): JsonResponse
    {
        $user = $request->user()->load(AccountExportResource::relations());
        $user->setRelation('connections', $connections->storedOf($user)->orderBy('connected_at')->get());
        $user->setRelation('sentMessages', $chatService->sentBy($user));

        return $this->respondData(new AccountExportResource($user));
    }

    /**
     * Genera otro código de recuperación, que sustituye al anterior. Exige la contraseña.
     */
    public function recoveryCode(GenerateRecoveryCodeRequest $request): JsonResponse
    {
        return $this->respondMutation('Código de recuperación generado.', [
            'recovery_code' => $request->user()->issueRecoveryCode(),
        ]);
    }

    /**
     * Borra la cuenta del usuario y sus datos (RGPD: supresión). Exige la contraseña.
     */
    public function destroy(DeleteAccountRequest $request, DeleteAccountAction $action): JsonResponse
    {
        $user = $request->user();

        // La regla está en UserPolicy::deleteOwnAccount: una cuenta de administrador no se borra desde el perfil.
        if ($user->cannot('deleteOwnAccount', $user)) {
            return $this->respondError('forbidden', 'Una cuenta de administrador no se puede borrar desde el perfil.', status: 403);
        }

        $action->execute($user);
        $this->endCurrentSession($request);

        return $this->respondMutation('Tu cuenta y tus datos se han borrado.');
    }
}

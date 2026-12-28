<?php

namespace App\Actions\Account;

use App\Jobs\ProcessUserAvatarJob;
use App\Models\Profile;
use App\Models\User;
use App\Services\Account\KudosService;
use App\Services\Media\RemoteImageException;
use App\Services\Media\TemporaryUploadStore;
use App\Services\Social\ConnectionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acción para actualizar el perfil del usuario: nombre de usuario, correo, datos del perfil y avatar.
 */
class UpdateProfileAction
{
    public function __construct(
        protected TemporaryUploadStore $uploads,
        private readonly ConnectionService $connectionService,
        private readonly KudosService $kudosService,
    ) {}

    /**
     * Actualiza el usuario y su perfil en una transacción y procesa el avatar después.
     *
     * @param  array  $data  Los datos validados; `avatar` puede ser un archivo subido o una URL.
     * @return array{profile: Profile, rewards: list<array{reason: string, label: string, kudos_amount: int}>} El perfil actualizado, con su `user`, y las recompensas dadas.
     *
     * @throws ValidationException si el nombre de usuario o el correo ya están en uso, la URL del avatar no se puede descargar o no se admite
     *                             o la fecha de nacimiento no permite el cambio (saveProfile).
     * @throws \Throwable
     */
    public function execute(User $user, array $data): array
    {
        $wasComplete = $user->profile->isComplete();

        try {
            $avatar = $this->uploads->resolve($data['avatar'] ?? null);
        } catch (RemoteImageException $e) {
            throw ValidationException::withMessages(['avatar' => $e->getMessage()]);
        }
        unset($data['avatar']);

        try {
            $this->updateUserAndProfile($user, $data);
        } catch (\Throwable $e) {
            // Sin el job, nadie borraría el temporal.
            $this->uploads->discard($avatar);

            throw $e;
        }

        // Fuera de la transacción: procesar la imagen es lento y no debe retener las filas.
        if ($avatar !== null) {
            ProcessUserAvatarJob::dispatchSync($user, $avatar);
        }

        $profile = $user->profile->fresh()->setRelation('user', $user);

        return [
            'profile' => $profile,
            'rewards' => ! $wasComplete && $profile->isComplete() ? $this->kudosService->processProfileCompleted($user) : [],
        ];
    }

    /**
     * @throws ValidationException
     */
    private function updateUserAndProfile(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            // Lo exige disconnectFromAll().
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            // Si la transacción se repite, el modelo ya daría por guardado lo que se deshizo.
            $user->refresh();

            try {
                $user->forceFill(Arr::only($data, ['username', 'email']))->save();
            } catch (UniqueConstraintViolationException $e) {
                throw ValidationException::withMessages(in_array('email', $e->columns, true)
                    ? ['email' => 'Ese correo ya está en uso.']
                    : ['username' => 'Ese nombre de usuario ya está en uso.']);
            }

            // Bloqueado: dos peticiones a la vez podrían gastar dos veces el único cambio de grupo de edad.
            $profile = $user->profile()->lockForUpdate()->firstOrFail();
            $wasEnabled = $profile->soulmates_enabled;
            $this->saveProfile($profile, Arr::except($data, ['username', 'email', 'password']));

            // Desactivarlo, a mano o por la fecha de nacimiento, retira el consentimiento con el que se conectó.
            if ($wasEnabled && ! $profile->soulmates_enabled) {
                $this->connectionService->disconnectFromAll($user);
            }
        }, 3); // Si una persona conectada borra a la vez su cuenta, bloquea lo mismo en otro orden (deadlock): se repite.
    }

    /**
     * Quien tiene de 14 a 17 años y quien es adulto no aparecen entre sí en «Almas gemelas». Para que nadie pase de un
     * grupo al otro cuando quiera, la fecha de nacimiento solo cambia de grupo una vez, y al hacerlo «Almas gemelas» se
     * desactiva. Cumplir 18 años no es un cambio: las dos fechas se miran con la edad de hoy.
     *
     * @throws ValidationException si ya cambió de grupo de edad o si activa «Almas gemelas» sin fecha de nacimiento.
     */
    private function saveProfile(Profile $profile, array $data): void
    {
        $wasEnabled = $profile->soulmates_enabled;
        $previousGroup = $profile->ageGroup() ?? $profile->last_age_group;

        $profile->fill($data);

        // Tocar cualquiera de ellos, donde sea y también para apagarlo, ya es decidir.
        if (Arr::hasAny($data, Profile::SOCIAL_SETTINGS)) {
            $profile->social_settings_decided = true;
        }

        $ageGroup = $profile->ageGroup();

        if ($ageGroup === null) {
            if ($profile->soulmates_enabled && ! $wasEnabled) {
                throw ValidationException::withMessages(['birthdate' => 'Para activar «Almas gemelas» hace falta tu fecha de nacimiento.']);
            }

            $profile->soulmates_enabled = false;
        } elseif ($previousGroup !== null && $ageGroup !== $previousGroup) {
            if ($profile->age_group_changed_at !== null) {
                throw ValidationException::withMessages([
                    'birthdate' => 'Ya has cambiado una vez entre menor y mayor de edad. Para corregir la fecha, escribe al correo de contacto de la política de privacidad.',
                ]);
            }

            $profile->age_group_changed_at = now();
            $profile->soulmates_enabled = $profile->soulmates_enabled && ! $wasEnabled;
        }

        // Solo se guarda mientras no hay fecha: si no, borrarla y poner otra no contaría como cambio.
        $profile->last_age_group = $ageGroup === null ? $previousGroup : null;
        $profile->save();
    }
}

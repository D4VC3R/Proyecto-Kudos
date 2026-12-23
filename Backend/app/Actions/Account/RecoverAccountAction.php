<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Support\RecoveryCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Recupera una cuenta con su código: cambia la contraseña, cierra todas sus sesiones y sustituye el código.
 */
class RecoverAccountAction
{
    /**
     * El bloqueo de la fila impide que dos peticiones a la vez usen el mismo código.
     *
     * @return string Código nuevo. Solo se puede leer aquí: en la base de datos queda su hash.
     *
     * @throws ValidationException con el mismo error si la cuenta no existe, no tiene código o no es ese.
     */
    public function execute(string $username, #[SensitiveParameter] string $code, #[SensitiveParameter] string $password): string
    {
        return DB::transaction(function () use ($username, $code, $password) {
            $user = User::query()->where('username', $username)->lockForUpdate()->first();

            if (! hash_equals((string) $user?->recovery_code_hash, RecoveryCode::hash($code))) {
                throw ValidationException::withMessages([
                    'recovery_code' => 'El nombre de usuario o el código de recuperación no son correctos.',
                ]);
            }

            $user->password = Hash::make($password);
            $newCode = $user->issueRecoveryCode();
            $user->revokeAllSessions();

            return $newCode;
        });
    }
}

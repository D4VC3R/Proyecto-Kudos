<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Usuario en la lista del panel de administración, y tras suspenderlo o quitarle la suspensión.
 *
 * @mixin User
 */
class AdminUserListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $banState = $this->banState();

        return [
            'id' => $this->id,
            'name' => $this->username,
            'email' => $this->email,
            'role' => $this->hasRole('admin') ? 'admin' : 'user',
            'is_banned' => $this->is_banned,
            'ban_state' => $banState,
            'ban_state_label' => match ($banState) {
                'active' => 'Activo',
                'temporary' => 'Suspendido temporalmente',
                'permanent' => 'Suspendido permanentemente',
                'expired' => 'Suspensión expirada',
            },
            'banned_until' => $this->banned_until?->toIso8601String(),
        ];
    }
}

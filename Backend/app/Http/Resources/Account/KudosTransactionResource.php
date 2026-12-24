<?php

namespace App\Http\Resources\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Un movimiento de kudos cargado con KudosHistoryService.
 *
 * @mixin KudosTransaction
 */
class KudosTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subject = $this->getRelation('subject');

        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'label' => KudosTransaction::label($this->reason, match (true) {
                $subject instanceof Category => $subject->name,
                $this->reason === KudosTransaction::REASON_MILESTONE => Str::afterLast($this->action_key, ':'),
                default => null,
            }),
            'kudos_amount' => $this->kudos_amount,
            'created_at' => $this->created_at->toIso8601String(),
            'subject' => match (true) {
                $subject instanceof Item => ['type' => 'item', 'id' => $subject->id, 'name' => $subject->name, 'category_slug' => $subject->category->slug],
                $subject instanceof UserList => ['type' => 'list', 'name' => $subject->title, 'slug' => $subject->slug],
                // `username` es para el enlace al perfil: null si no es público.
                $subject instanceof User => ['type' => 'user', 'name' => $subject->username, 'username' => $subject->publicUsername()],
                default => null,
            },
        ];
    }
}

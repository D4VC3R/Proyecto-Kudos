<?php

namespace App\Jobs;

use App\Services\Social\UserAffinityService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Recalcula las personas afines de un bloque de usuarios. Va en la cola 'catalog'.
 */
class RecalculateUserAffinitiesJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 170;

    /**
     * @param  list<string>  $userIds
     */
    public function __construct(public array $userIds)
    {
        $this->onQueue('catalog');
    }

    public function handle(UserAffinityService $affinities): void
    {
        $affinities->recalculate($this->userIds);
    }
}

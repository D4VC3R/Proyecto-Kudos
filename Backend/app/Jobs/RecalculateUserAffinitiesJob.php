<?php

namespace App\Jobs;

use App\Services\Social\UserAffinityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Recalcula las personas afines de un bloque de usuarios. Va en la cola 'catalog'.
 */
class RecalculateUserAffinitiesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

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

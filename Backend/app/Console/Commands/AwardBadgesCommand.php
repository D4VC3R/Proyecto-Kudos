<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Account\BadgeService;
use Illuminate\Console\Command;

/**
 * Da las insignias que ya se merecían antes de que existieran, o de que bajara su objetivo. Se puede repetir y no avisa.
 */
class AwardBadgesCommand extends Command
{
    protected $signature = 'kudos:award-badges';

    protected $description = 'Da las insignias ya merecidas y aún no concedidas, sin enviar avisos';

    public function handle(BadgeService $badges): int
    {
        $awarded = 0;

        User::query()->lazyById()->each(function (User $user) use ($badges, &$awarded) {
            $awarded += $badges->award($user, array_keys(config('kudos.badges')), notify: false);
        });

        $this->info("Insignias concedidas: {$awarded}");

        return self::SUCCESS;
    }
}

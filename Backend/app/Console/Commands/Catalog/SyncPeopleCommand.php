<?php

namespace App\Console\Commands\Catalog;

use App\Jobs\Catalog\SyncPersonJob;
use App\Models\Person;
use Illuminate\Console\Command;

/**
 * Encola la ficha de las personas con títulos suficientes que no la tienen o la tienen con más de
 * catalog.refresh_older_than_days días.
 */
class SyncPeopleCommand extends Command
{
    protected $signature = 'catalog:sync-people';

    protected $description = 'Encola las fichas de personas que faltan o que toca refrescar en la cola catalog';

    public function handle(): int
    {
        $ids = Person::query()
            ->withEnoughTitles()
            ->where(fn ($q) => $q->whereNull('profile_synced_at')
                ->orWhere('profile_synced_at', '<', now()->subDays(config('catalog.refresh_older_than_days'))))
            // Primero los refrescos (PostgreSQL deja los null al final): a los 180 días la purga vacía la ficha.
            ->orderBy('profile_synced_at')
            ->limit(config('catalog.people.batch'))
            ->pluck('id');

        $ids->each(fn (int $id) => SyncPersonJob::dispatch($id));

        $this->info("Encoladas {$ids->count()} fichas de personas en la cola catalog.");

        return self::SUCCESS;
    }
}

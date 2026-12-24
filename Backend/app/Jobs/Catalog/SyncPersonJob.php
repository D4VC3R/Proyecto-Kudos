<?php

namespace App\Jobs\Catalog;

use App\Catalog\PersonSynchronizer;
use App\Models\Person;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use UnexpectedValueException;

/**
 * Pide o refresca la ficha de una persona. Lo encola catalog:sync-people. Cola 'catalog'.
 */
class SyncPersonJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 120;

    /** El candado de unicidad dura como mucho una hora aunque el worker muera a mitad. */
    public int $uniqueFor = 3600;

    public function __construct(public int $personId)
    {
        $this->onQueue('catalog');
    }

    public function uniqueId(): string
    {
        return (string) $this->personId;
    }

    public function handle(PersonSynchronizer $synchronizer): void
    {
        $person = Person::query()->find($this->personId);

        if ($person === null) {
            return;
        }

        try {
            $synchronizer->sync($person);
        } catch (UnexpectedValueException $e) {
            // Una respuesta que no se entiende no se arregla reintentando.
            $this->fail($e);
        }
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Nivel que corresponde a un total de kudos (`kudos.levels`). No se guarda: los kudos no se gastan ni se pierden,
 * así que tampoco baja.
 */
class KudosLevel
{
    /**
     * @return array{number: int, name: string, min_kudos: int}
     */
    public static function current(int $totalKudos): array
    {
        return self::all()->last(fn (array $level) => $level['min_kudos'] <= $totalKudos);
    }

    /**
     * @return array{number: int, name: string, min_kudos: int, missing_kudos: int}|null Null en el último nivel.
     */
    public static function next(int $totalKudos): ?array
    {
        $next = self::all()->first(fn (array $level) => $level['min_kudos'] > $totalKudos);

        return $next === null ? null : [...$next, 'missing_kudos' => $next['min_kudos'] - $totalKudos];
    }

    private static function all(): Collection
    {
        return collect(config('kudos.levels'))
            ->map(fn (int $minKudos, string $name) => ['name' => $name, 'min_kudos' => $minKudos])
            ->values()
            ->map(fn (array $level, int $index) => ['number' => $index + 1, ...$level]);
    }
}

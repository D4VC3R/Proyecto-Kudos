<?php

namespace App\Catalog\Providers;

use Generator;

/**
 * Recorre varios listados paginados a la vez, página a página y de uno en uno (A0, B0, A1, B1…), sin repetir
 * elementos, hasta que todos se agoten o quien lo recorre pare. Así los más prioritarios no tapan a los demás.
 */
final class InterleavedPager
{
    /**
     * @param  array<int|string, mixed>  $sources  los listados (rutas, cláusulas…), en orden de prioridad
     * @param  callable(mixed, int): array{0: iterable<string>, 1: bool}  $fetchPage  recibe el listado y la página
     *                                                                                (desde 0) y devuelve [external_ids, listado agotado]
     * @return Generator<int, string>
     */
    public static function take(array $sources, callable $fetchPage, int $maxPages): Generator
    {
        $seen = [];

        for ($page = 0; $sources !== [] && $page < $maxPages; $page++) {
            foreach ($sources as $index => $source) {
                [$ids, $exhausted] = $fetchPage($source, $page);

                foreach ($ids as $id) {
                    if (! isset($seen[$id])) {
                        $seen[$id] = true;

                        yield $id;
                    }
                }

                if ($exhausted) {
                    unset($sources[$index]);
                }
            }
        }
    }
}

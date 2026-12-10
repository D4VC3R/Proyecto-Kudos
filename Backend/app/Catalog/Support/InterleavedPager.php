<?php

namespace App\Catalog\Support;

use App\Catalog\Data\CatalogItemData;
use Generator;

/**
 * Recorre varios listados paginados a la vez, página a página y de uno en uno (A0, B0, A1, B1…), sin repetir
 * elementos, hasta $limit o hasta que todos se agoten. Así los más prioritarios no tapan a los demás.
 */
final class InterleavedPager
{
    /**
     * @param  array<int|string, mixed>  $sources  los listados (rutas, cláusulas…), en orden de prioridad
     * @param  callable(mixed, int): array{0: iterable<CatalogItemData>, 1: bool}  $fetchPage  recibe el listado y la página
     *                                                                                         (desde 0) y devuelve [elementos, listado agotado]
     * @return Generator<int, CatalogItemData>
     */
    public static function take(array $sources, callable $fetchPage, int $limit, int $maxPages): Generator
    {
        if ($limit <= 0) {
            return;
        }

        $seen = [];

        for ($page = 0; $sources !== [] && $page < $maxPages; $page++) {
            foreach ($sources as $index => $source) {
                [$items, $exhausted] = $fetchPage($source, $page);

                foreach ($items as $data) {
                    if (isset($seen[$data->externalId])) {
                        continue;
                    }

                    $seen[$data->externalId] = true;

                    yield $data;

                    if (count($seen) >= $limit) {
                        return;
                    }
                }

                if ($exhausted) {
                    unset($sources[$index]);
                }
            }
        }
    }
}

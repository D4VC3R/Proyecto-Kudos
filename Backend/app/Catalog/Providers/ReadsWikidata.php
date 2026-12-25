<?php

namespace App\Catalog\Providers;

use App\Catalog\Support\Qid;
use Illuminate\Support\Sleep;

/** Lo común a los proveedores que leen entidades y listados de Wikidata. */
trait ReadsWikidata
{
    /**
     * Hace una consulta y, después, una pausa igual a lo que ha tardado: WDQS da a cada cliente 60 s de proceso
     * por minuto y un listado encadena decenas de consultas; sin la pausa llegan los 429. También se espera si la
     * consulta falla (los errores cuentan en la cuota).
     *
     * @param  callable(): list<array<string, mixed>>  $query
     * @return list<array<string, mixed>>
     */
    protected function paced(callable $query): array
    {
        $start = hrtime(true);

        try {
            return $query();
        } finally {
            Sleep::for((int) ceil((hrtime(true) - $start) / 1_000_000))->milliseconds();
        }
    }

    /**
     * Declaraciones de una propiedad sin las deprecated y con valor. Con $truthyOnly, si hay alguna preferred,
     * solo esas (como wdt: en SPARQL).
     *
     * @param  array<string, mixed>  $entity
     * @return list<array<string, mixed>>
     */
    protected function statements(array $entity, string $property, bool $truthyOnly = true): array
    {
        $statements = [];

        foreach ((array) ($entity['claims'][$property] ?? []) as $statement) {
            if (! is_array($statement) || ($statement['rank'] ?? 'normal') === 'deprecated') {
                continue;
            }

            if (($statement['mainsnak']['snaktype'] ?? null) !== 'value') {
                continue;
            }

            $statements[] = $statement;
        }

        return $truthyOnly ? $this->bestRanked($statements) : $statements;
    }

    /**
     * Las preferred o, si no hay ninguna, todas.
     *
     * @param  list<array<string, mixed>>  $statements
     * @return list<array<string, mixed>>
     */
    protected function bestRanked(array $statements): array
    {
        $preferred = array_values(array_filter($statements, fn (array $s) => ($s['rank'] ?? 'normal') === 'preferred'));

        return $preferred !== [] ? $preferred : $statements;
    }

    /**
     * @param  list<array<string, mixed>>  $statements
     * @return list<string>
     */
    protected function entityIds(array $statements): array
    {
        $ids = [];

        foreach ($statements as $statement) {
            $id = $statement['mainsnak']['datavalue']['value']['id'] ?? null;

            if (Qid::isValid($id) && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}

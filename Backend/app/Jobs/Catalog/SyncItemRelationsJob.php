<?php

namespace App\Jobs\Catalog;

use App\Catalog\Clients\WikidataClient;
use App\Catalog\Support\Qid;
use App\Models\Item;
use App\Models\ItemRelation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Sustituye las relaciones de un lote de ítems por las que tienen ahora en Wikidata, con una sola petición. Si falla, se
 * quedan las que había. No guarda las que excluye discovery.relations. Lo encola catalog:sync-relations. Cola 'catalog'.
 */
class SyncItemRelationsJob implements ShouldQueue
{
    use Queueable;

    /** Sin P941 (inspirado en), que casi siempre es una influencia: relacionaba «Logan» con «El precio del poder». */
    private const TYPES = [
        'P840' => ItemRelation::TYPE_SET_IN,
        'P144' => ItemRelation::TYPE_BASED_ON,
        'P179' => ItemRelation::TYPE_SAGA,
    ];

    /** La consulta tarda menos de un segundo: con este tope, los tres intentos del cliente caben en $timeout. */
    private const SPARQL_TIMEOUT_SECONDS = 30;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 120;

    /** @param  list<string>  $itemIds */
    public function __construct(public array $itemIds)
    {
        $this->onQueue('catalog');
    }

    public function handle(WikidataClient $wikidata): void
    {
        $itemIds = Item::query()->whereKey($this->itemIds)->whereNotNull('wikidata_id')->pluck('id', 'wikidata_id');

        if ($itemIds->isEmpty()) {
            return;
        }

        ['excluded_targets' => $excludedTargets, 'excluded_pairs' => $excludedPairs] = config('discovery.relations');
        $relations = [];

        foreach ($wikidata->sparql($this->query($itemIds->keys()->all()), self::SPARQL_TIMEOUT_SECONDS) as $binding) {
            $source = Qid::fromEntityUri($binding['item']['value']);
            $target = Qid::fromEntityUri($binding['value']['value']);

            // Un valor desconocido («algún valor») no es una entidad.
            if ($target !== null && ! in_array($target, [...$excludedTargets, ...$excludedPairs[$source] ?? []], true)) {
                $relations[] = [
                    'item_id' => $itemIds[$source],
                    'type' => self::TYPES[basename($binding['property']['value'])],
                    'target_wikidata_id' => $target,
                ];
            }
        }

        DB::transaction(function () use ($itemIds, $relations) {
            ItemRelation::query()->whereIn('item_id', $itemIds)->delete();
            ItemRelation::query()->insert($relations);
        });
    }

    /**
     * SPARQL y no wbgetentities, que solo sabe devolver todas las propiedades: 50 ítems ocupan 7 MB en lugar de 40 KB.
     * wdt: ya descarta los valores obsoletos y los que tienen otro preferido.
     *
     * @param  list<string>  $qids
     */
    private function query(array $qids): string
    {
        $items = 'wd:'.implode(' wd:', $qids);
        $properties = 'wdt:'.implode(' wdt:', array_keys(self::TYPES));

        return <<<SPARQL
SELECT ?item ?property ?value WHERE {
  VALUES ?item { {$items} }
  VALUES ?property { {$properties} }
  ?item ?property ?value .
}
SPARQL;
    }
}

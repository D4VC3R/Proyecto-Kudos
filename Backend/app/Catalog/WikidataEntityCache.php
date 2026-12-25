<?php

namespace App\Catalog;

use App\Catalog\Clients\WikidataClient;
use App\Catalog\Providers\NormalizesProviderPayload;
use App\Catalog\Support\SoftFail;
use Illuminate\Support\Facades\Cache;

/**
 * Etiquetas de las entidades de Wikidata y resumen (título de eswiki y descripción en español) para el DescriptionResolver, cacheados.
 *
 * Un proveedor que descarga la entidad completa para construir la ficha la deja aquí resumida, así que
 * el resolver no la vuelve a pedir. Solo se guarda el resumen, porque la entidad con sus claims es grande.
 */
final class WikidataEntityCache
{
    use NormalizesProviderPayload;

    public function __construct(private readonly WikidataClient $wikidata) {}

    /**
     * Resumen de la entidad (de la caché o, si no está, de Wikidata), o null si no existe. Lanza si la fuente falla.
     *
     * @return array{eswiki: ?string, description_es: ?string}|null
     */
    public function summary(string $qid): ?array
    {
        return SoftFail::rememberNullable(self::key($qid), fn () => $this->project($this->wikidata->getEntity($qid)));
    }

    /**
     * Guarda el resumen de una entidad que el llamador ya ha descargado.
     *
     * @param  array<string, mixed>  $entity
     */
    public function remember(string $qid, array $entity): void
    {
        SoftFail::putNullable(self::key($qid), $this->project($entity));
    }

    /**
     * Etiquetas de varias entidades, sin las que no tienen. Las que no están en la caché se piden juntas.
     *
     * @param  list<string>  $qids
     * @return array<string, string> QID => etiqueta, en el orden de $qids
     */
    public function labels(array $qids): array
    {
        $key = fn (string $qid) => "catalog:wikidata:label:{$qid}";
        $fetched = $this->wikidata->labels(array_values(array_filter($qids, fn (string $qid) => Cache::missing($key($qid)))));
        $labels = [];

        foreach ($qids as $qid) {
            $labels[$qid] = SoftFail::rememberNullable($key($qid), fn () => $fetched[$qid] ?? null);
        }

        return array_filter($labels);
    }

    private static function key(string $qid): string
    {
        return 'catalog:wikidata:entity:'.$qid;
    }

    /**
     * @param  array<string, mixed>|null  $entity
     * @return array{eswiki: ?string, description_es: ?string}|null
     */
    private function project(?array $entity): ?array
    {
        if ($entity === null) {
            return null;
        }

        return [
            'eswiki' => $this->text(data_get($entity, 'sitelinks.eswiki.title')),
            'description_es' => $this->text(data_get($entity, 'descriptions.es.value')),
        ];
    }
}

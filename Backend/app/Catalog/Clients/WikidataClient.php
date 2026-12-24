<?php

namespace App\Catalog\Clients;

use App\Catalog\Support\Qid;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Cliente de Wikidata (fuentes-externas §4): API de entidades y SPARQL, con el límite compartido de Wikimedia.
 */
final class WikidataClient
{
    use UsesWikimediaQuota;

    /** Máximo de entidades por petición de wbgetentities. */
    private const ENTITIES_CHUNK = 50;

    public const API_URL = 'https://www.wikidata.org/w/api.php';

    public const SPARQL_URL = 'https://query.wikidata.org/sparql';

    /**
     * Entidad de Wikidata con etiquetas y descripciones (es, mul, en), el sitelink de eswiki y los claims;
     * null si no existe.
     *
     * @return array<string, mixed>|null
     *
     * @throws InvalidArgumentException si el QID está mal formado
     * @throws RequestException ante un 429/5xx persistente
     */
    public function getEntity(string $qid): ?array
    {
        $entities = $this->fetchEntities([strtoupper(trim($qid))], 'labels|descriptions|sitelinks|claims', ['sitefilter' => 'eswiki']);
        $entity = reset($entities);

        return is_array($entity) && ! array_key_exists('missing', $entity) ? $entity : null;
    }

    /**
     * Etiquetas de varias entidades (es, si no mul y si no en; fuentes-externas §2), pedidas por lotes; null las que no
     * existen o no tienen etiqueta.
     *
     * @param  list<string>  $qids
     * @return array<string, ?string> QID => etiqueta
     *
     * @throws InvalidArgumentException si algún QID está mal formado
     * @throws RequestException ante un 429/5xx persistente
     */
    public function labels(array $qids): array
    {
        $labels = [];

        foreach (array_chunk($qids, self::ENTITIES_CHUNK) as $chunk) {
            $labels += array_map(self::labelOf(...), $this->fetchEntities($chunk, 'labels'));
        }

        return $labels;
    }

    /**
     * Etiqueta de una entidad ya descargada: es, si no mul y si no en; null si no tiene ninguna.
     *
     * @param  array<string, mixed>  $entity
     */
    public static function labelOf(array $entity): ?string
    {
        foreach (['es', 'mul', 'en'] as $language) {
            $value = $entity['labels'][$language]['value'] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * QID del único ítem de Wikidata con la declaración $property = $value (haswbstatement de CirrusSearch,
     * P5794 = slug de IGDB, P1733 = appid de Steam), o null si no hay ninguno o hay varios (ambiguo).
     * Un valor con caracteres fuera de [A-Za-z0-9._-] devuelve null sin hacer peticiones.
     *
     * @throws InvalidArgumentException si la propiedad está mal formada
     * @throws RequestException ante un 429/5xx persistente
     */
    public function findByStatement(string $property, string $value): ?string
    {
        if (preg_match('/^P[1-9]\d*$/', $property) !== 1) {
            throw new InvalidArgumentException("Propiedad de Wikidata no válida: '{$property}'.");
        }

        $value = trim($value);

        if (preg_match('/^[A-Za-z0-9._-]+$/', $value) !== 1) {
            return null;
        }

        $data = $this->mediaWiki(self::API_URL, [
            'action' => 'query',
            'list' => 'search',
            'srsearch' => "haswbstatement:{$property}={$value}",
            'srnamespace' => 0,
            'srlimit' => 2,
            'srprop' => '',
            'formatversion' => 2,
        ]) ?? throw new RuntimeException('La búsqueda de Wikidata no responde.'); // una búsqueda sin resultados no da 404

        $hits = $data['query']['search'] ?? [];

        if (! is_array($hits) || count($hits) !== 1) {
            return null;
        }

        $title = $hits[0]['title'] ?? null;

        return Qid::isValid($title) ? $title : null;
    }

    /**
     * Ejecuta una consulta SPARQL y devuelve las filas (results.bindings).
     *
     * @param  int|null  $timeoutSeconds  null: catalog.providers.wikimedia.sparql_timeout_seconds
     * @return list<array<string, array{type: string, value: string}>>
     *
     * @throws RequestException
     * @throws RuntimeException si la respuesta llega cortada: WDQS responde 200 aunque agote su tiempo a mitad de las filas
     */
    public function sparql(string $query, ?int $timeoutSeconds = null): array
    {
        $response = $this->request()
            ->timeout($timeoutSeconds ?? config('catalog.providers.wikimedia.sparql_timeout_seconds'))
            ->accept('application/sparql-results+json')
            ->get(self::SPARQL_URL, ['query' => $query, 'format' => 'json']);

        $response->throw();

        return $response->json('results.bindings')
            ?? throw new RuntimeException('La respuesta de la consulta SPARQL no se puede leer.');
    }

    /**
     * wbgetentities de varios QID con las propiedades pedidas. La clave es siempre el QID pedido, también en una redirección.
     *
     * @param  list<string>  $qids
     * @param  array<string, mixed>  $extra  parámetros adicionales
     * @return array<string, array<string, mixed>>
     *
     * @throws InvalidArgumentException si algún QID está mal formado
     * @throws RequestException ante un 429/5xx persistente
     */
    private function fetchEntities(array $qids, string $props, array $extra = []): array
    {
        foreach ($qids as $qid) {
            if (! Qid::isValid($qid)) {
                throw new InvalidArgumentException("QID de Wikidata no válido: '{$qid}'.");
            }
        }

        $data = $this->mediaWiki(self::API_URL, [
            'action' => 'wbgetentities',
            'ids' => implode('|', $qids),
            'props' => $props,
            'languages' => 'es|mul|en',
            ...$extra,
        ]);

        return (array) ($data['entities'] ?? []);
    }
}

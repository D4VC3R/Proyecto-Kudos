<?php

namespace App\Catalog\Clients;

use App\Catalog\Clients\Concerns\UsesWikimediaQuota;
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
        return $this->fetchEntity($qid, 'labels|descriptions|sitelinks|claims', ['sitefilter' => 'eswiki']);
    }

    /**
     * Etiqueta de una entidad (es, si no mul y si no en; fuentes-externas §2), o null si no existe o no tiene etiqueta.
     *
     * @throws InvalidArgumentException si el QID está mal formado
     * @throws RequestException ante un 429/5xx persistente
     */
    public function label(string $qid): ?string
    {
        $entity = $this->fetchEntity($qid, 'labels');

        return $entity === null ? null : self::labelOf($entity);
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
     * F4-01: P5794 = slug de IGDB, P1733 = appid de Steam), o null si no hay ninguno o hay varios (ambiguo).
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

        $response = $this->request()->get(self::API_URL, [
            'action' => 'query',
            'list' => 'search',
            'srsearch' => "haswbstatement:{$property}={$value}",
            'srnamespace' => 0,
            'srlimit' => 2,
            'srprop' => '',
            'format' => 'json',
            'formatversion' => 2,
        ])->throw();

        if ($response->json('error') !== null) {
            throw new RuntimeException('Wikidata devolvió un error: '.$response->json('error.code'));
        }

        $hits = $response->json('query.search') ?? [];

        if (! is_array($hits) || count($hits) !== 1) {
            return null;
        }

        $title = $hits[0]['title'] ?? null;

        return Qid::isValid($title) ? $title : null;
    }

    /**
     * Ejecuta una consulta SPARQL y devuelve las filas (results.bindings).
     *
     * @return list<array<string, array{type: string, value: string}>>
     *
     * @throws RequestException
     */
    public function sparql(string $query): array
    {
        $response = $this->request()
            ->timeout((int) config('catalog.providers.wikimedia.sparql_timeout_seconds', 60))
            ->accept('application/sparql-results+json')
            ->get(self::SPARQL_URL, ['query' => $query, 'format' => 'json']);

        $response->throw();

        return $response->json('results.bindings') ?? [];
    }

    /**
     * wbgetentities de un solo QID con las propiedades pedidas; null si no existe.
     *
     * @param  array<string, mixed>  $extra  parámetros adicionales (van antes de `format`)
     * @return array<string, mixed>|null
     *
     * @throws InvalidArgumentException si el QID está mal formado
     * @throws RequestException ante un 429/5xx persistente
     */
    private function fetchEntity(string $qid, string $props, array $extra = []): ?array
    {
        $qid = strtoupper(trim($qid));

        if (! Qid::isValid($qid)) {
            throw new InvalidArgumentException("QID de Wikidata no válido: '{$qid}'.");
        }

        $response = $this->request()->get(self::API_URL, [
            'action' => 'wbgetentities',
            'ids' => $qid,
            'props' => $props,
            'languages' => 'es|mul|en',
            ...$extra,
            'format' => 'json',
        ]);

        if ($response->notFound()) {
            return null;
        }

        $response->throw();

        if ($response->json('error.code') === 'no-such-entity') {
            return null;
        }

        if ($response->json('error') !== null) {
            throw new RuntimeException('Wikidata devolvió un error: '.$response->json('error.code'));
        }

        // Si el QID es una redirección, la entidad puede venir con la clave del destino.
        $entities = (array) $response->json('entities', []);
        $entity = $entities[$qid] ?? (reset($entities) ?: null);

        if (! is_array($entity) || array_key_exists('missing', $entity)) {
            return null;
        }

        return $entity;
    }
}

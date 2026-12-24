<?php

namespace App\Catalog;

use App\Catalog\Clients\WikipediaClient;
use App\Catalog\Support\SoftFail;
use App\Catalog\Support\Sources;
use Illuminate\Support\Str;

/**
 * Rellena la descripción en español de una ficha que el proveedor no trae (pipeline-catalogo §4, paso 2).
 *
 * Cadena, en este orden:
 * 1. La descripción del proveedor, si la hay (no se hace ninguna petición).
 * 2. El resumen de Wikipedia ES, a partir de `sitelinks.eswiki` del QID de Wikidata (el título nunca se adivina).
 * 3. La descripción corta en español de Wikidata más un resumen de los atributos de la ficha.
 * 4. La descripción de respaldo del proveedor (la de Steam en inglés, solo como último recurso).
 * 5. Nada: `description = null`. Nunca se inventa una plantilla.
 *
 * Un fallo de Wikimedia no aborta la importación: se deja un aviso en el log y se pasa al siguiente paso.
 * Como el fallo no se cachea, el siguiente refresco lo reintenta. Las respuestas correctas se cachean
 * (por QID y por título) en el store por defecto (Redis en producción) durante `cache_days` días.
 */
final class DescriptionResolver
{
    /** Atributos que resumen la plantilla de Wikidata, en este orden (pipeline §4, paso 2.3). */
    private const SUMMARY_FIELDS = [
        'genres' => 'Géneros',
        'directors' => 'Dirección',
        'creators' => 'Creación',
        'networks' => 'Cadenas',
        'countries' => 'Países',
        'runtime' => 'Duración',
        'seasons' => 'Temporadas',
        'developers' => 'Desarrollo',
        'platforms' => 'Plataformas',
    ];

    public function __construct(
        private readonly WikidataEntityCache $entities,
        private readonly WikipediaClient $wikipedia,
    ) {}

    /** Devuelve el DTO con la mejor descripción disponible (o con null si no hay ninguna). */
    public function resolve(CatalogItemData $data): CatalogItemData
    {
        if (filled($data->description)) {
            return $data;
        }

        if ($data->wikidataId === null) {
            return $this->fallback($data);
        }

        $entity = $this->entity($data->wikidataId);

        if ($entity === null) {
            return $this->fallback($data);
        }

        if ($entity['eswiki'] !== null) {
            $summary = $this->summary($entity['eswiki']);

            if ($summary !== null) {
                return $data->withDescription($summary['extract'], Sources::WIKIPEDIA_ES, $summary['url']);
            }
        }

        if ($entity['description_es'] !== null) {
            return $data->withDescription(
                $this->wikidataText($entity['description_es'], $data->attributes),
                Sources::WIKIDATA,
                Sources::WIKIDATA_ENTITY_URL.$data->wikidataId,
            );
        }

        return $this->fallback($data);
    }

    /**
     * Resumen de Wikipedia ES de una entidad de Wikidata, o null si no tiene artículo o falla la consulta.
     *
     * @return array{title: string, extract: string, url: string}|null
     */
    public function wikipediaSummary(string $qid): ?array
    {
        $title = $this->entity($qid)['eswiki'] ?? null;

        return $title === null ? null : $this->summary($title);
    }

    /** Último paso: la descripción de respaldo del proveedor (Steam en inglés) o, si no hay, null. */
    private function fallback(CatalogItemData $data): CatalogItemData
    {
        if (filled($data->fallbackDescription)) {
            return $data->withDescription($data->fallbackDescription, $data->fallbackDescriptionSource, $data->fallbackDescriptionUrl);
        }

        return $data->withDescription(null, null, null);
    }

    /**
     * Solo lo necesario de la entidad de Wikidata (título de eswiki y descripción en español), o null si no existe
     * o falla la consulta.
     *
     * @return array{eswiki: ?string, description_es: ?string}|null
     */
    private function entity(string $qid): ?array
    {
        return SoftFail::orNull(
            fn () => $this->entities->summary($qid),
            'Catálogo: no se pudo consultar Wikidata; se sigue sin su descripción.',
            ['qid' => $qid],
        );
    }

    /**
     * Resumen de Wikipedia ES para un título, o null si no existe o falla la consulta.
     *
     * @return array{title: string, extract: string, url: string}|null
     */
    private function summary(string $title): ?array
    {
        return SoftFail::orNull(
            fn () => SoftFail::rememberNullable('catalog:wikipedia:es:summary:'.sha1($title), fn () => $this->wikipedia->summary($title)),
            'Catálogo: no se pudo consultar Wikipedia ES; se prueba con Wikidata.',
            ['title' => $title],
        );
    }

    /**
     * Descripción corta de Wikidata en frase (mayúscula inicial y punto final) seguida de los atributos que
     * resumen la ficha: "Géneros: Drama. Dirección: David Fincher. Duración: 139 min."
     *
     * @param  array<string, mixed>  $attributes
     */
    private function wikidataText(string $description, array $attributes): string
    {
        $sentence = Str::ucfirst(trim($description));

        if (! preg_match('/[.!?…]$/u', $sentence)) {
            $sentence .= '.';
        }

        $parts = [$sentence];

        foreach (self::SUMMARY_FIELDS as $key => $label) {
            $value = $attributes[$key] ?? null;

            if (is_array($value)) {
                $value = implode(', ', array_filter($value, fn ($v) => is_string($v) && trim($v) !== ''));
            } elseif (is_int($value) && $value > 0) {
                $value = $key === 'runtime' ? "{$value} min" : (string) $value;
            } else {
                $value = '';
            }

            if ($value !== '') {
                $parts[] = "{$label}: {$value}.";
            }
        }

        return implode(' ', $parts);
    }
}

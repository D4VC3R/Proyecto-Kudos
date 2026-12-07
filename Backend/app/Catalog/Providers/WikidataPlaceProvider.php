<?php

namespace App\Catalog\Providers;

use App\Catalog\CatalogImporter;
use App\Catalog\Clients\CommonsClient;
use App\Catalog\Clients\WikidataClient;
use App\Catalog\Contracts\CatalogProvider;
use App\Catalog\Contracts\RecognizesExternalIds;
use App\Catalog\Data\CatalogItemData;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Proveedor de destinos (Wikidata y Commons, F4-02). Alcance: estados soberanos, ciudades de más de
 * catalog.places.min_city_population habitantes y capitales de provincia españolas, todos con sitelink eswiki
 * y foto (P18). Wikidata es el proveedor principal (external_id = QID, su fuente es la única y principal).
 * La foto es la de Commons y solo se guarda si tiene licencia (y autor, si Commons exige atribución). La descripción la pone el
 * DescriptionResolver (Wikipedia ES por eswiki o, si no, Wikidata). Es una lista cerrada: sin búsqueda bajo demanda.
 * Se recorren todos los estados soberanos vigentes: un país sin foto o sin eswiki no entra, pero sus ciudades sí (y las de
 * Países Bajos y Dinamarca, que usan otro P17).
 */
final class WikidataPlaceProvider implements CatalogProvider, RecognizesExternalIds
{
    public const PROVIDER_KEY = CatalogImporter::WIKIDATA_PROVIDER;

    public const CATEGORY_SLUG = 'destinos';

    public const SITE_URL = 'https://www.wikidata.org/wiki/';

    public const SPAIN = 'Q29';

    /** P31 que hacen de un lugar un país: estado soberano y país. */
    public const COUNTRY_CLASSES = ['Q3624078', 'Q6256'];

    public const KIND_COUNTRY = 'país';

    public const KIND_CITY = 'ciudad';

    public const EARTH = 'http://www.wikidata.org/entity/Q2';

    public const IMAGE_ROLE = 'poster';

    /**
     * Estados soberanos cuyas ciudades usan otro ítem en P17 (F4-02): el Reino de los Países Bajos → Países Bajos (Q55)
     * y el Reino de Dinamarca → Dinamarca (Q35). Sus ciudades se piden también con ese P17.
     */
    public const CITY_COUNTRY_ALIASES = ['Q29999' => ['Q55'], 'Q756617' => ['Q35']];

    /**
     * Clases que sacan a un ítem del alcance (cualquier subclase, vía P31/P279*): condado (incluye los de EE. UU.),
     * provincia, área metropolitana y municipio de México. Wikidata los mezcla con las ciudades y son divisiones
     * administrativas, no destinos a los que viajar.
     */
    public const EXCLUDED_CITY_CLASSES = ['Q28575', 'Q34876', 'Q1907114', 'Q1952852'];

    /**
     * Clases cuyas instancias directas no se excluyen nunca: una ciudad que además es provincia o área metropolitana
     * (Berlín, Tokio, Pekín) cuelga de una clase excluida por herencia y, sin esta lista, se perdería.
     * scopeCondition() añade más excepciones (ver su docblock).
     */
    public const CITY_CLASSES = ['Q515', 'Q1549591', 'Q200250', 'Q5119'];

    /**
     * Destinos que entran siempre aunque sus clases los saquen del alcance: en Wikidata, Filadelfia (Q1345) solo es
     * «ciudad de Pensilvania» (que no desciende de «ciudad») y «ciudad-condado consolidada», que comparte con los
     * distritos de Nueva York; Halifax (Q2141) es municipio regional y área metropolitana, sin ninguna clase de ciudad.
     * Ninguna regla por clases los salva sin devolver al alcance distritos o áreas metropolitanas.
     */
    public const ALWAYS_IN_SCOPE = ['Q1345', 'Q2141'];

    /** Candidatos por consulta de classify(): el VALUES de WDQS se mantiene corto. */
    private const CLASSIFY_CHUNK = 100;

    /** attribute_schema de `destinos` (lo siembran CategorySeeder y la migración de activación, F4-02). */
    public const ATTRIBUTE_SCHEMA = [
        ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'region', 'label' => 'Región', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
        ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'population', 'label' => 'Población', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'coordinates', 'label' => 'Coordenadas', 'type' => 'coordinates', 'filterable' => false, 'show_in_card' => false],
    ];

    public function __construct(
        private readonly WikidataClient $wikidata,
        private readonly CommonsClient $commons,
    ) {}

    public function key(): string
    {
        return self::PROVIDER_KEY;
    }

    /** true si el external_id es un QID de Wikidata. No hace peticiones. */
    public function recognizes(string $externalId): bool
    {
        return preg_match('/^Q[1-9]\d*$/', $externalId) === 1;
    }

    /**
     * Destinos es una lista cerrada que se carga con fetchNew (F4-02): no hay búsqueda bajo demanda
     * (catalog.categories.destinos.on_demand = false, la API responde 422 antes de llegar aquí).
     */
    public function search(string $query): array
    {
        return [];
    }

    /**
     * Ficha completa. Las excepciones de Wikidata y de Commons no se capturan: el job falla y se reintenta,
     * y no se pisan los datos ni las fotos actuales con datos parciales.
     */
    public function fetch(string $externalId): ?CatalogItemData
    {
        if (! $this->recognizes($externalId)) {
            throw new InvalidArgumentException("El external_id '{$externalId}' no es un QID de Wikidata.");
        }

        $entity = $this->wikidata->getEntity($externalId);

        if ($entity === null) {
            return null;
        }

        $name = WikidataClient::labelOf($entity) ?? $this->text(data_get($entity, 'sitelinks.eswiki.title'));

        if ($name === null) {
            throw new UnexpectedValueException("Wikidata devolvió un lugar sin nombre para '{$externalId}'.");
        }

        $kind = array_intersect($this->entityIds($entity, 'P31', truthyOnly: false), self::COUNTRY_CLASSES) !== []
            ? self::KIND_COUNTRY
            : self::KIND_CITY;

        // Un país no repite su propio nombre.
        $countryId = $this->entityIds($entity, 'P17')[0] ?? null;
        $country = $countryId !== null && $countryId !== $externalId ? $this->countryLabel($countryId) : null;

        $population = $this->population($entity);

        // La región solo se pide a las ciudades (a un país no le corresponde) y deja propagar los errores de WDQS.
        $region = $kind === self::KIND_CITY && $countryId !== null && $countryId !== $externalId
            ? $this->region($externalId, $countryId)
            : null;

        $fileName = $this->stringValue($entity, 'P18');

        // El P18 de algunos países es un mapa de situación: se sustituye por la foto de su capital.
        if ($kind === self::KIND_COUNTRY && $fileName !== null && self::looksLikeMap($fileName)) {
            $fileName = $this->capitalPhoto($entity, $externalId);
        }

        $attributes = array_filter([
            'kind' => $kind,
            'region' => $region,
            'country' => $country,
            'population' => $population,
            'coordinates' => $this->coordinates($entity),
        ], fn ($value) => $value !== null);

        return new CatalogItemData(
            provider: self::PROVIDER_KEY,
            externalId: $externalId,
            categorySlug: self::CATEGORY_SLUG,
            name: $name,
            originalTitle: null,
            description: null,              // la pone el DescriptionResolver (Wikipedia ES por eswiki, o Wikidata)
            descriptionSource: null,
            descriptionUrl: null,
            releasedAt: null,
            attributes: $attributes,
            popularity: (float) ($population ?? 0),
            wikidataId: $externalId,
            sourceUrl: self::SITE_URL.$externalId,
            images: $this->images($externalId, $fileName),
        );
    }

    /**
     * España (el país, sus capitales de provincia y sus ciudades) y después el resto de países por población,
     * cada uno con sus ciudades. Los DTO son parciales (QID, nombre y población): la ficha completa la da fetch().
     * Si la consulta de un país falla, se repite una vez al final (plan B).
     *
     * @return \Generator<int, CatalogItemData>
     */
    public function fetchNew(int $limit): iterable
    {
        if ($limit <= 0) {
            return;
        }

        $seen = [];

        foreach ($this->listing() as $row) {
            if (isset($seen[$row['qid']])) {
                continue;
            }

            $seen[$row['qid']] = true;

            yield $this->partial($row);

            if (count($seen) >= $limit) {
                return;
            }
        }
    }

    /**
     * Filas del listado, por país: el país y, después, sus ciudades (una consulta SPARQL cada vez; al ser un
     * generador, solo se hacen si el límite no se ha alcanzado). Plan B: las consultas que fallan (un timeout de
     * WDQS por carga) se repiten una vez al final; si vuelven a fallar, queda un error en el log con los países.
     * Se recorren todos los estados soberanos vigentes: un país sin foto o sin eswiki no entra, pero sus ciudades sí
     * (y las de Países Bajos y Dinamarca, que usan otro P17).
     *
     * @return \Generator<int, array{qid: string, name: ?string, population: ?int, in_scope: bool, is_city: bool, lat: ?float, lng: ?float, country: string}>
     */
    private function listing(): \Generator
    {
        // Una consulta para todos los países; un fallo aquí aborta (sin países no hay nada que paginar).
        $countries = $this->rows($this->countriesQuery());
        // España primero (público español); el resto, por población, como viene de la consulta.
        $countries = array_merge(
            array_values(array_filter($countries, fn (array $row) => $row['qid'] === self::SPAIN)),
            array_values(array_filter($countries, fn (array $row) => $row['qid'] !== self::SPAIN)),
        );
        $failed = [];

        foreach ($countries as $country) {
            // El país solo entra con foto y eswiki (alcance de la ficha); sus ciudades se piden igualmente.
            if ($country['in_scope']) {
                yield $country;
            }

            $queries = $country['qid'] === self::SPAIN ? [$this->spanishCapitalsQuery()] : [];

            foreach ([$country['qid'], ...(self::CITY_COUNTRY_ALIASES[$country['qid']] ?? [])] as $cityCountry) {
                $queries[] = $this->citiesQuery($cityCountry);
            }

            foreach ($queries as $query) {
                try {
                    yield from $this->pacedRows($query);
                } catch (StrayRequestException $e) {
                    throw $e;
                } catch (HttpClientException|RuntimeException $e) {
                    Log::warning('Catálogo: falló una consulta SPARQL de destinos; se repetirá al final.', [
                        'country' => $country['qid'],
                        'error' => $e->getMessage(),
                    ]);
                    $failed[] = ['country' => $country['qid'], 'query' => $query];
                }
            }
        }

        $stillFailing = [];

        if ($failed !== []) {
            // Un minuto: la ventana de la cuota de WDQS (un 429 o un pico de carga suelen pasar en ese tiempo).
            Sleep::for(60)->seconds();
        }

        foreach ($failed as $retry) {
            try {
                yield from $this->pacedRows($retry['query']);
            } catch (StrayRequestException $e) {
                throw $e;
            } catch (HttpClientException|RuntimeException $e) {
                $stillFailing[] = $retry['country'];
            }
        }

        if ($stillFailing !== []) {
            Log::error('Catálogo: no se pudieron listar las ciudades de algunos países de destinos; vuelve a lanzar catalog:fetch-new --category=destinos.', [
                'countries' => array_values(array_unique($stillFailing)),
            ]);
        }
    }

    /**
     * Filas de una consulta de ciudades y, después, una pausa igual a lo que ha tardado (F4-02): WDQS da a cada
     * cliente 60 s de proceso por minuto y el listado encadena unas 200 consultas; sin la pausa llegan los 429.
     * También se espera si la consulta falla (los errores cuentan en la cuota).
     *
     * @return list<array{qid: string, name: ?string, population: ?int, in_scope: bool, is_city: bool, lat: ?float, lng: ?float, country: string}>
     */
    private function pacedRows(string $query): array
    {
        $start = hrtime(true);

        try {
            return $this->rows($query);
        } finally {
            $this->pause($start);
        }
    }

    /**
     * Resultado de una consulta SPARQL con la misma pausa que pacedRows().
     *
     * @return list<array<string, mixed>>
     */
    private function pacedSparql(string $query): array
    {
        $start = hrtime(true);

        try {
            return $this->wikidata->sparql($query);
        } finally {
            $this->pause($start);
        }
    }

    /** Pausa igual a lo que ha tardado la consulta que empezó en $start (hrtime en nanosegundos). */
    private function pause(int $start): void
    {
        Sleep::for((int) ceil((hrtime(true) - $start) / 1_000_000))->milliseconds();
    }

    /**
     * Filas de una consulta, sin los duplicados (la ciudad y su municipio, que Wikidata lista como dos ítems).
     *
     * @return list<array{qid: string, name: ?string, population: ?int, in_scope: bool, is_city: bool, lat: ?float, lng: ?float, country: string}>
     */
    private function rows(string $query): array
    {
        $rows = [];

        foreach ($this->wikidata->sparql($query) as $binding) {
            $uri = $binding['item']['value'] ?? null;

            if (! is_string($uri) || preg_match('~/entity/(Q[1-9]\d*)$~', $uri, $match) !== 1) {
                continue;
            }

            $qid = $match[1];
            $label = $binding['itemLabel']['value'] ?? null;
            $name = is_string($label) && trim($label) !== '' && trim($label) !== $qid ? trim($label) : null;
            $value = $binding['maxPopulation']['value'] ?? null;
            $point = $binding['coords']['value'] ?? null;
            $hasPoint = is_string($point)
                && preg_match('/^Point\(([-\d.eE+]+) ([-\d.eE+]+)\)$/', trim($point), $coords) === 1;

            $rows[] = [
                'qid' => $qid,
                'name' => $name,
                'population' => is_numeric($value) ? (int) round((float) $value) : null,
                // Países: se recorren todos para listar sus ciudades, pero solo entran con foto y eswiki.
                'in_scope' => ($binding['hasImage']['value'] ?? 'true') !== 'false'
                    && ($binding['hasEswiki']['value'] ?? 'true') !== 'false',
                'is_city' => ($binding['isCity']['value'] ?? 'false') === 'true',
                // WKT: Point(longitud latitud).
                'lat' => $hasPoint ? (float) $coords[2] : null,
                'lng' => $hasPoint ? (float) $coords[1] : null,
                // Cada consulta es de un solo país: los duplicados se buscan dentro de ella.
                'country' => '',
            ];
        }

        $duplicates = self::duplicates($rows);

        if ($duplicates !== []) {
            Log::info('Catálogo: se descartan destinos duplicados (ciudad y su municipio).', ['qids' => $duplicates]);

            $rows = array_values(array_filter($rows, fn (array $row) => ! in_array($row['qid'], $duplicates, true)));
        }

        return $rows;
    }

    /**
     * QID que hay que descartar por ser el mismo lugar que otro candidato: mismo país, mismo nombre y a menos de
     * catalog.places.duplicate_radius_km. Se conserva la ciudad (instancia directa de «ciudad») y, entre iguales, la más
     * poblada y, a igualdad, el QID más bajo. Sin coordenadas no se puede comparar y el candidato se conserva.
     *
     * @param  list<array{qid: string, name: ?string, country: ?string, lat: ?float, lng: ?float, is_city: bool, population: ?int}>  $candidates
     * @return list<string>
     */
    public static function duplicates(array $candidates): array
    {
        $radius = (float) config('catalog.places.duplicate_radius_km', 25);
        $groups = [];

        foreach ($candidates as $candidate) {
            $name = $candidate['name'] ?? null;

            if ($name === null || trim($name) === '') {
                continue;
            }

            $groups[mb_strtolower(trim($name)).'|'.($candidate['country'] ?? '')][] = $candidate;
        }

        $discard = [];

        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }

            usort($group, fn (array $a, array $b) => [$b['is_city'], $b['population'] ?? 0, (int) substr($a['qid'], 1)]
                <=> [$a['is_city'], $a['population'] ?? 0, (int) substr($b['qid'], 1)]);

            $kept = [];

            foreach ($group as $candidate) {
                if ($candidate['lat'] === null || $candidate['lng'] === null) {
                    $kept[] = $candidate;

                    continue;
                }

                $isDuplicate = false;

                foreach ($kept as $other) {
                    if ($other['lat'] !== null && $other['lng'] !== null
                        && self::distanceKm($candidate['lat'], $candidate['lng'], $other['lat'], $other['lng']) < $radius) {
                        $isDuplicate = true;

                        break;
                    }
                }

                if ($isDuplicate) {
                    $discard[] = $candidate['qid'];
                } else {
                    $kept[] = $candidate;
                }
            }
        }

        return $discard;
    }

    /** Distancia en km entre dos puntos (haversine). */
    private static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * 6371 * asin(min(1.0, sqrt($a)));
    }

    /**
     * Para cada QID válido, si está dentro del alcance de destinos (no es un condado, provincia, área metropolitana
     * o municipio de México, salvo las excepciones de scopeCondition()) y si es instancia directa de «ciudad».
     * Los QID que Wikidata no devuelve no aparecen en el resultado. Las excepciones de WDQS se propagan.
     *
     * @param  list<string>  $qids
     * @return array<string, array{in_scope: bool, is_city: bool}>
     */
    public function classify(array $qids): array
    {
        $valid = array_values(array_unique(array_filter($qids, fn ($qid) => is_string($qid) && $this->recognizes($qid))));
        $result = [];

        foreach (array_chunk($valid, self::CLASSIFY_CHUNK) as $chunk) {
            $values = implode(' ', array_map(fn (string $qid) => "wd:{$qid}", $chunk));
            $query = "SELECT ?item ?inScope ?isCity WHERE { VALUES ?item { {$values} } BIND(({$this->scopeCondition()}) AS ?inScope) BIND(EXISTS { ?item wdt:P31 wd:Q515 } AS ?isCity) }";

            foreach ($this->pacedSparql($query) as $binding) {
                $uri = $binding['item']['value'] ?? null;

                if (! is_string($uri) || preg_match('~/entity/(Q[1-9]\d*)$~', $uri, $match) !== 1) {
                    continue;
                }

                $result[$match[1]] = [
                    'in_scope' => ($binding['inScope']['value'] ?? 'true') !== 'false',
                    'is_city' => ($binding['isCity']['value'] ?? 'false') === 'true',
                ];
            }
        }

        return $result;
    }

    /**
     * Región (la división administrativa de primer nivel bajo el país, vía P131) de una ciudad, o null si no hay o
     * Wikidata solo da el QID sin etiqueta. Las excepciones de WDQS se propagan.
     */
    private function region(string $qid, string $countryQid): ?string
    {
        $query = "SELECT ?region ?regionLabel WHERE { wd:{$qid} wdt:P131+ ?region . ?region wdt:P131 wd:{$countryQid} . SERVICE wikibase:label { bd:serviceParam wikibase:language \"es,mul,en\". } } LIMIT 1";

        foreach ($this->wikidata->sparql($query) as $binding) {
            $label = $binding['regionLabel']['value'] ?? null;

            if (is_string($label) && trim($label) !== '' && preg_match('/^Q[1-9]\d*$/', trim($label)) !== 1) {
                return trim($label);
            }
        }

        return null;
    }

    /** true si el nombre del archivo parece un mapa de situación (SVG, «map» o «locator»). */
    private static function looksLikeMap(string $fileName): bool
    {
        $name = strtolower($fileName);

        return str_ends_with($name, '.svg') || str_contains($name, 'map') || str_contains($name, 'locator');
    }

    /**
     * Foto de la capital (primer P36) de un país cuyo P18 es un mapa; null si no hay capital, no tiene P18 o también
     * parece un mapa. Las excepciones de Wikidata se propagan.
     *
     * @param  array<string, mixed>  $entity
     */
    private function capitalPhoto(array $entity, string $qid): ?string
    {
        $capitalId = $this->entityIds($entity, 'P36')[0] ?? null;

        if ($capitalId === null) {
            return null;
        }

        $capital = $this->wikidata->getEntity($capitalId);
        $fileName = $capital !== null ? $this->stringValue($capital, 'P18') : null;

        if ($fileName === null || self::looksLikeMap($fileName)) {
            return null;
        }

        Log::info('Catálogo: el P18 del país es un mapa; se usa la foto de su capital.', [
            'qid' => $qid, 'capital' => $capitalId, 'file' => $fileName,
        ]);

        return $fileName;
    }

    /** @param  array{qid: string, name: ?string, population: ?int, in_scope: bool, is_city: bool, lat: ?float, lng: ?float, country: string}  $row */
    private function partial(array $row): CatalogItemData
    {
        return new CatalogItemData(
            provider: self::PROVIDER_KEY,
            externalId: $row['qid'],
            categorySlug: self::CATEGORY_SLUG,
            name: $row['name'] ?? $row['qid'],
            originalTitle: null,
            description: null,
            descriptionSource: null,
            descriptionUrl: null,
            releasedAt: null,
            attributes: [],
            popularity: (float) ($row['population'] ?? 0),
            wikidataId: $row['qid'],
            sourceUrl: self::SITE_URL.$row['qid'],
            images: [],
        );
    }

    private function countriesQuery(): string
    {
        return <<<'SPARQL'
SELECT ?item ?itemLabel ?hasImage ?hasEswiki (MAX(?population) AS ?maxPopulation) WHERE {
  ?item wdt:P31 wd:Q3624078 .
  FILTER NOT EXISTS { ?item wdt:P31 wd:Q3024240 }
  FILTER NOT EXISTS { ?item wdt:P576 [] }
  BIND(EXISTS { ?item wdt:P18 [] } AS ?hasImage)
  BIND(EXISTS { ?article schema:about ?item ; schema:isPartOf <https://es.wikipedia.org/> } AS ?hasEswiki)
  OPTIONAL { ?item wdt:P1082 ?population }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "es,mul,en". }
}
GROUP BY ?item ?itemLabel ?hasImage ?hasEswiki
ORDER BY DESC(?maxPopulation)
SPARQL;
    }

    /**
     * $countryQid ya está validado (sale de rows()). Ciudades y municipios (P31/P279*: en Wikidata muchas ciudades,
     * como Madrid, son "municipio" y no "ciudad"). El orden de las condiciones es deliberado (optimizer "None"):
     * primero la población con rangeSafe (el filtro usa el índice y quedan unos miles de candidatos en todo el mundo)
     * y después el país. Empezar por wdt:P17 agota los 60 s de WDQS en EE. UU. o Alemania (millones de ítems).
     * El umbral va como decimal (300000.0): P1082 es xsd:decimal y, con un entero, Blazegraph no resuelve el rango con
     * el índice (Andorra, sin ciudades, tardaba 25 s; con el decimal, 1,4 s).
     * La exclusión de condados, provincias y áreas metropolitanas (scopeCondition) va la última, después de la
     * población y del país: así solo se evalúa sobre los pocos candidatos que quedan y no sobre todo Wikidata.
     * Las coordenadas y si el ítem es instancia directa de «ciudad» salen para detectar duplicados (rows()).
     * Las etiquetas se piden fuera de la agregación.
     */
    private function citiesQuery(string $countryQid): string
    {
        $min = (int) config('catalog.places.min_city_population', 300000);
        $scope = $this->scopeCondition();

        return <<<SPARQL
SELECT ?item ?itemLabel ?maxPopulation ?coords ?isCity WHERE {
  {
    SELECT ?item (MAX(?population) AS ?maxPopulation) (SAMPLE(?coord) AS ?coords) (SAMPLE(?direct) AS ?isCity) WHERE {
      hint:Query hint:optimizer "None" .
      ?item wdt:P1082 ?population .
      hint:Prior hint:rangeSafe true .
      FILTER(?population > {$min}.0)
      ?item wdt:P17 wd:{$countryQid} .
      FILTER NOT EXISTS { ?item wdt:P576 [] }
      ?item wdt:P18 [] .
      ?article schema:about ?item ; schema:isPartOf <https://es.wikipedia.org/> .
      ?item wdt:P31/wdt:P279* ?class .
      VALUES ?class { wd:Q515 wd:Q15284 }
      FILTER({$scope})
      OPTIONAL { ?item wdt:P625 ?coord }
      BIND(EXISTS { ?item wdt:P31 wd:Q515 } AS ?direct)
    }
    GROUP BY ?item
  }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "es,mul,en". }
}
ORDER BY DESC(?maxPopulation)
SPARQL;
    }

    /**
     * Condición SPARQL del alcance: un ítem entra si se cumple alguna de estas alternativas:
     * 1. es instancia directa de una clase de ciudad (CITY_CLASSES);
     * 2. no es, por herencia, de ninguna clase excluida (EXCLUDED_CITY_CLASSES);
     * 3. está en ALWAYS_IN_SCOPE;
     * 4. ninguna de sus clases P31 directas es excluida sin ser también de ciudad (una provincia, un condado, un área
     *    metropolitana) y alguna es de ciudad sin ser excluida. Por eso entra Esmirna (municipio metropolitano y
     *    ciudad portuaria) y no entran los municipios metropolitanos de Sudáfrica (solo la clase mixta) ni las áreas
     *    metropolitanas con la clase «megaciudad».
     * Se usa MINUS porque WDQS evalúa mal un FILTER NOT EXISTS anidado dentro de EXISTS.
     */
    private function scopeCondition(): string
    {
        $values = fn (array $qids, string $glue = ' ') => implode($glue, array_map(fn (string $qid) => "wd:{$qid}", $qids));
        $kept = $values(self::CITY_CLASSES);
        $excluded = $values(self::EXCLUDED_CITY_CLASSES);
        $always = $values(self::ALWAYS_IN_SCOPE, ', ');

        return "EXISTS { ?item wdt:P31 ?keptClass . VALUES ?keptClass { {$kept} } }"
            ." || NOT EXISTS { ?item wdt:P31/wdt:P279* ?excludedClass . VALUES ?excludedClass { {$excluded} } }"
            ." || ?item IN ({$always})"
            ." || (NOT EXISTS { ?item wdt:P31 ?adminClass . ?adminClass wdt:P279* ?excludedRoot . VALUES ?excludedRoot { {$excluded} } MINUS { ?adminClass wdt:P279* wd:Q515 } }"
            ." && EXISTS { ?item wdt:P31 ?cityClass . ?cityClass wdt:P279* wd:Q515 . MINUS { ?cityClass wdt:P279* ?cityExcluded . VALUES ?cityExcluded { {$excluded} } } })";
    }

    private function spanishCapitalsQuery(): string
    {
        return <<<'SPARQL'
SELECT ?item ?itemLabel (MAX(?population) AS ?maxPopulation) WHERE {
  ?province wdt:P31 wd:Q162620 ;
            wdt:P36 ?item .
  ?item wdt:P17 wd:Q29 .
  FILTER EXISTS { ?item wdt:P18 [] }
  FILTER EXISTS { ?article schema:about ?item ; schema:isPartOf <https://es.wikipedia.org/> }
  OPTIONAL { ?item wdt:P1082 ?population }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "es,mul,en". }
}
GROUP BY ?item ?itemLabel
ORDER BY DESC(?maxPopulation)
SPARQL;
    }

    /**
     * Declaraciones de una propiedad sin las deprecated y con valor. Con $truthyOnly, si hay alguna preferred,
     * solo esas (como wdt: en SPARQL).
     *
     * @param  array<string, mixed>  $entity
     * @return list<array<string, mixed>>
     */
    private function statements(array $entity, string $property, bool $truthyOnly = true): array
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

        if ($truthyOnly) {
            $preferred = array_values(array_filter($statements, fn (array $s) => ($s['rank'] ?? 'normal') === 'preferred'));

            if ($preferred !== []) {
                return $preferred;
            }
        }

        return $statements;
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return list<string>
     */
    private function entityIds(array $entity, string $property, bool $truthyOnly = true): array
    {
        $ids = [];

        foreach ($this->statements($entity, $property, $truthyOnly) as $statement) {
            $id = $statement['mainsnak']['datavalue']['value']['id'] ?? null;

            if (is_string($id) && preg_match('/^Q[1-9]\d*$/', $id) === 1 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @param  array<string, mixed>  $entity */
    private function stringValue(array $entity, string $property): ?string
    {
        foreach ($this->statements($entity, $property) as $statement) {
            $value = $statement['mainsnak']['datavalue']['value'] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /** Población (P1082): la declaración con la fecha P585 más reciente; si ninguna tiene fecha, la primera. */
    private function population(array $entity): ?int
    {
        $best = null;
        $bestTime = null;

        foreach ($this->statements($entity, 'P1082') as $statement) {
            $amount = $statement['mainsnak']['datavalue']['value']['amount'] ?? null;

            if (! is_string($amount) || ! is_numeric(ltrim($amount, '+'))) {
                continue;
            }

            $value = (int) round((float) ltrim($amount, '+'));

            if ($value <= 0) {
                continue;
            }

            $time = $statement['qualifiers']['P585'][0]['datavalue']['value']['time'] ?? null;
            $time = is_string($time) ? $time : null;

            if ($best === null) {
                $best = $value;
                $bestTime = $time;

                continue;
            }

            if ($time !== null && ($bestTime === null || strcmp($time, $bestTime) > 0)) {
                $best = $value;
                $bestTime = $time;
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array{lat: float, lng: float}|null
     */
    private function coordinates(array $entity): ?array
    {
        foreach ($this->statements($entity, 'P625') as $statement) {
            $value = $statement['mainsnak']['datavalue']['value'] ?? null;

            if (! is_array($value)) {
                continue;
            }

            $globe = $value['globe'] ?? null;

            if ($globe !== null && $globe !== self::EARTH) {
                continue;
            }

            $lat = $value['latitude'] ?? null;
            $lng = $value['longitude'] ?? null;

            if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                continue;
            }

            return ['lat' => round((float) $lat, 6), 'lng' => round((float) $lng, 6)];
        }

        return null;
    }

    private function countryLabel(string $qid): ?string
    {
        // Cache::remember() no guarda null: se envuelve en ['value' => …] para cachear también "sin etiqueta".
        return Cache::remember(
            "catalog:wikidata:label:{$qid}",
            now()->addDays((int) config('catalog.providers.wikimedia.cache_days', 7)),
            fn () => ['value' => $this->wikidata->label($qid)],
        )['value'];
    }

    /**
     * La foto de Commons solo se guarda con licencia. Sin autor se guarda igualmente si Commons no exige atribución
     * (dominio público); si la exige, el autor es el usuario que la subió y, sin él, no se guarda. Las excepciones de
     * Commons se propagan.
     *
     * @return list<array{url: string, role: string, license: string, author: ?string, source_url: string}>
     */
    private function images(string $qid, ?string $fileName): array
    {
        if ($fileName === null) {
            return [];
        }

        $info = $this->commons->imageInfo($fileName);

        if ($info === null) {
            Log::info('Catálogo: la foto de Commons no existe; el destino se importa sin foto.', ['qid' => $qid, 'file' => $fileName]);

            return [];
        }

        if ($info['license'] === null) {
            Log::warning('Catálogo: la foto de Commons no tiene licencia o autor; no se guarda.', ['qid' => $qid, 'file' => $fileName]);

            return [];
        }

        $author = $info['author'] ?? ($info['attribution_required'] ? $info['uploader'] : null);

        if ($author === null && $info['attribution_required']) {
            Log::warning('Catálogo: la foto de Commons no tiene licencia o autor; no se guarda.', ['qid' => $qid, 'file' => $fileName]);

            return [];
        }

        return [[
            'url' => CommonsClient::filePathUrl($fileName, (int) config('catalog.places.image_width', 1280)),
            'role' => self::IMAGE_ROLE,
            'license' => $info['license'],
            'author' => $author,
            'source_url' => $info['source_url'],
        ]];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

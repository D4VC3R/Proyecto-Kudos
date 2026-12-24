<?php

namespace App\Catalog\Providers;

use App\Catalog\CatalogItemData;
use App\Catalog\Clients\CommonsClient;
use App\Catalog\Clients\WikidataClient;
use App\Catalog\Support\Qid;
use App\Catalog\Support\SoftFail;
use App\Catalog\Support\Sources;
use App\Catalog\WikidataEntityCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use NumberFormatter;
use Throwable;
use UnexpectedValueException;

/**
 * Proveedor de destinos (Wikidata y Commons). Alcance: estados soberanos, ciudades de más de
 * catalog.places.min_city_population habitantes y capitales de provincia españolas, todos con sitelink eswiki
 * y foto (P18). Wikidata es el proveedor principal (external_id = QID, su fuente es la única y principal).
 * La foto es la de Commons y solo se guarda si tiene licencia (y autor, si Commons exige atribución). La descripción la pone el
 * DescriptionResolver (Wikipedia ES por eswiki o, si no, Wikidata). Es una lista cerrada: sin búsqueda bajo demanda.
 * Se recorren todos los estados soberanos vigentes: un país sin foto o sin eswiki no entra, pero sus ciudades sí (y las de
 * Países Bajos y Dinamarca, que usan otro P17).
 */
final class WikidataPlaceProvider implements CatalogProvider
{
    use NormalizesProviderPayload;

    public const CATEGORY_SLUG = 'destinos';

    public const SPAIN = 'Q29';

    /** P31 que hacen de un lugar un país: estado soberano y país. */
    public const COUNTRY_CLASSES = ['Q3624078', 'Q6256'];

    public const KIND_COUNTRY = 'país';

    public const KIND_CITY = 'ciudad';

    public const EARTH = 'http://www.wikidata.org/entity/Q2';

    public const IMAGE_ROLE = 'poster';

    /**
     * Estados soberanos cuyas ciudades usan otro ítem en P17: el Reino de los Países Bajos → Países Bajos (Q55)
     * y el Reino de Dinamarca → Dinamarca (Q35). Sus ciudades se piden también con ese P17.
     */
    public const CITY_COUNTRY_ALIASES = ['Q29999' => ['Q55'], 'Q756617' => ['Q35']];

    /** Candidatos por consulta de classify(): el VALUES de WDQS se mantiene corto. */
    private const CLASSIFY_CHUNK = 100;

    /** attribute_schema de `destinos` (lo siembran CategorySeeder y la migración de activación). */
    public const ATTRIBUTE_SCHEMA = [
        ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'region', 'label' => 'Región', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
        ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'population', 'label' => 'Población', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'coordinates', 'label' => 'Coordenadas', 'type' => 'coordinates', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'area', 'label' => 'Superficie', 'type' => 'number', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'elevation', 'label' => 'Altitud', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'languages', 'label' => 'Idioma oficial', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'currencies', 'label' => 'Moneda', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'time_zones', 'label' => 'Huso horario', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'demonym', 'label' => 'Gentilicio', 'type' => 'string', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'founded', 'label' => 'Fundación', 'type' => 'string', 'filterable' => false, 'show_in_card' => false],
    ];

    /** Unidades de P2046 y su equivalencia en km². */
    private const AREA_UNITS = [
        'Q712226' => 1, // kilómetro cuadrado
        'Q25343' => 0.000001, // metro cuadrado
        'Q35852' => 0.01, // hectárea
        'Q232291' => 2.589988110336, // milla cuadrada
        'Q81292' => 0.0040468564224, // acre
    ];

    /** Unidades de P2044 y su equivalencia en metros. */
    private const ELEVATION_UNITS = [
        'Q11573' => 1, // metro
        'Q828224' => 1000, // kilómetro
        'Q3710' => 0.3048, // pie
    ];

    /** Valor de P1264 de los husos que solo rigen en verano. */
    private const SUMMER_TIME = 'Q36669';

    public function __construct(
        private readonly WikidataClient $wikidata,
        private readonly CommonsClient $commons,
        private readonly WikidataEntityCache $entities,
    ) {}

    public function key(): string
    {
        return Sources::WIKIDATA;
    }

    /** El external_id de Wikidata es el QID. */
    public function recognizes(string $externalId): bool
    {
        return Qid::isValid($externalId);
    }

    /**
     * Destinos es una lista cerrada que se carga con fetchNew: no hay búsqueda bajo demanda
     * (catalog.categories.destinos.on_demand = false, la API responde 422 antes de llegar aquí).
     */
    public function search(string $query): array
    {
        return [];
    }

    /**
     * Ficha completa. Las excepciones de Wikidata y de Commons no se capturan, salvo en los lugares de interés: el job
     * falla y se reintenta, y no se pisan los datos ni las fotos actuales con datos parciales.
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

        // El resolver de descripciones necesita de esta misma entidad el sitelink y la descripción: se le deja
        // resumida para que no repita la petición a Wikidata.
        $this->entities->remember($externalId, $entity);

        $name = WikidataClient::labelOf($entity) ?? $this->text(data_get($entity, 'sitelinks.eswiki.title'));

        if ($name === null) {
            throw new UnexpectedValueException("Wikidata devolvió un lugar sin nombre para '{$externalId}'.");
        }

        $kind = array_intersect($this->entityIds($this->statements($entity, 'P31', truthyOnly: false)), self::COUNTRY_CLASSES) !== []
            ? self::KIND_COUNTRY
            : self::KIND_CITY;

        // Un país no repite su propio nombre.
        $countryId = $this->entityIds($this->statements($entity, 'P17'))[0] ?? null;
        $countryIds = $countryId !== null && $countryId !== $externalId ? [$countryId] : [];

        // Los idiomas oficiales y las monedas solo se guardan en los países.
        $wholePlace = fn (array $statement) => ! isset($statement['qualifiers']['P518']);
        $languageIds = $kind === self::KIND_COUNTRY ? $this->entityIds($this->currentStatements($entity, 'P37', $wholePlace)) : [];
        $currencyIds = $kind === self::KIND_COUNTRY ? $this->entityIds($this->currentStatements($entity, 'P38', $wholePlace)) : [];
        $timeZoneIds = $this->entityIds($this->currentStatements($entity, 'P421', fn (array $statement) => ! in_array(
            self::SUMMER_TIME,
            data_get($statement, 'qualifiers.P1264.*.datavalue.value.id', []),
            true,
        )));

        $labels = $this->labels([...$countryIds, ...$languageIds, ...$currencyIds, ...$timeZoneIds]);
        $labelsOf = fn (array $qids) => array_values(array_intersect_key($labels, array_flip($qids)));

        $area = $this->quantity($this->currentStatements($entity, 'P2046', $wholePlace), self::AREA_UNITS);
        $elevation = $this->quantity($this->currentStatements($entity, 'P2044', $wholePlace), self::ELEVATION_UNITS);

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

        $coordinates = $this->coordinates($entity);

        $attributes = $this->withoutEmpty([
            'kind' => $kind,
            'region' => $region,
            'country' => $labelsOf($countryIds)[0] ?? null,
            'population' => $population,
            'coordinates' => $coordinates,
            'area' => $area !== null ? round($area, 2) : null,
            'elevation' => $elevation !== null ? (int) round($elevation) : null,
            'languages' => $labelsOf($languageIds),
            'currencies' => $labelsOf($currencyIds),
            'time_zones' => $labelsOf($timeZoneIds),
            'demonym' => $this->demonym($entity),
            'founded' => $this->founded($entity),
        ]);

        return new CatalogItemData(
            provider: Sources::WIKIDATA,
            externalId: $externalId,
            categorySlug: self::CATEGORY_SLUG,
            name: $name,
            // Sin descripción: la pone el DescriptionResolver (Wikipedia ES por eswiki, o Wikidata).
            attributes: $attributes,
            popularity: (float) ($population ?? 0),
            wikidataId: $externalId,
            sourceUrl: Sources::WIKIDATA_ENTITY_URL.$externalId,
            images: $this->images($externalId, $fileName),
            landmarks: SoftFail::orNull(
                fn () => $kind === self::KIND_COUNTRY
                    ? $this->landmarks(WikidataPlaceQueries::countryLandmarks([$externalId, ...(self::CITY_COUNTRY_ALIASES[$externalId] ?? [])]))
                    : $this->landmarks(WikidataPlaceQueries::cityLandmarks($externalId), $coordinates),
                'Catálogo: fallaron los lugares de interés; el destino conserva los que tenía.',
                ['qid' => $externalId],
            ),
        );
    }

    /**
     * Coordenadas de la capital de un país, o null si no se conocen. Las excepciones de Wikidata se propagan.
     *
     * @return array{lat: float, lng: float}|null
     */
    public function capitalCoordinates(string $countryQid): ?array
    {
        $country = $this->wikidata->getEntity($countryQid);
        $capital = $country !== null ? $this->capital($country) : null;

        return $capital !== null ? $this->coordinates($capital) : null;
    }

    /**
     * España (el país, sus capitales de provincia y sus ciudades) y después el resto de países por población,
     * cada uno con sus ciudades. Si la consulta de un país falla, se repite una vez al final (plan B).
     */
    public function fetchNew(): iterable
    {
        $seen = [];

        foreach ($this->listing() as ['qid' => $qid]) {
            if (! isset($seen[$qid])) {
                $seen[$qid] = true;

                yield $qid;
            }
        }
    }

    /**
     * Filas del listado, por país: el país y, después, sus ciudades (una consulta SPARQL cada vez; al ser un
     * generador, solo se hacen si se sigue recorriendo). Plan B: las consultas que fallan (un timeout de
     * WDQS por carga) se repiten una vez al final; si vuelven a fallar, queda un error en el log con los países.
     *
     * @return \Generator<int, array{qid: string, name: ?string, population: ?int, in_scope: bool, is_city: bool, lat: ?float, lng: ?float, country: string}>
     */
    private function listing(): \Generator
    {
        // Una consulta para todos los países; un fallo aquí aborta (sin países no hay nada que paginar).
        $countries = $this->rows(WikidataPlaceQueries::countries());
        // España primero (público español); el resto, por población, como viene de la consulta.
        $countries = array_merge(
            array_values(array_filter($countries, fn (array $row) => $row['qid'] === self::SPAIN)),
            array_values(array_filter($countries, fn (array $row) => $row['qid'] !== self::SPAIN)),
        );
        $failed = [];

        foreach ($countries as $country) {
            if ($country['in_scope']) {
                yield $country;
            }

            $queries = $country['qid'] === self::SPAIN ? [WikidataPlaceQueries::spanishCapitals()] : [];

            foreach ([$country['qid'], ...(self::CITY_COUNTRY_ALIASES[$country['qid']] ?? [])] as $cityCountry) {
                $queries[] = WikidataPlaceQueries::cities($cityCountry);
            }

            foreach ($queries as $query) {
                $rows = SoftFail::attempt(
                    fn () => $this->paced(fn () => $this->rows($query)),
                    function (Throwable $e) use ($country, $query, &$failed) {
                        Log::warning('Catálogo: falló una consulta SPARQL de destinos; se repetirá al final.', [
                            'country' => $country['qid'],
                            'error' => $e->getMessage(),
                        ]);
                        $failed[] = ['country' => $country['qid'], 'query' => $query];

                        return [];
                    },
                );

                yield from $rows;
            }
        }

        $stillFailing = [];

        if ($failed !== []) {
            // Un minuto: la ventana de la cuota de WDQS (un 429 o un pico de carga suelen pasar en ese tiempo).
            Sleep::for(60)->seconds();
        }

        foreach ($failed as $retry) {
            $rows = SoftFail::attempt(
                fn () => $this->paced(fn () => $this->rows($retry['query'])),
                function (Throwable $e) use ($retry, &$stillFailing) {
                    $stillFailing[] = $retry['country'];

                    return [];
                },
            );

            yield from $rows;
        }

        if ($stillFailing !== []) {
            Log::error('Catálogo: no se pudieron listar las ciudades de algunos países de destinos; vuelve a lanzar catalog:fetch-new --category=destinos.', [
                'countries' => array_values(array_unique($stillFailing)),
            ]);
        }
    }

    /**
     * Hace una consulta y, después, una pausa igual a lo que ha tardado: WDQS da a cada cliente 60 s de proceso
     * por minuto y el listado encadena unas 200 consultas; sin la pausa llegan los 429. También se espera si la
     * consulta falla (los errores cuentan en la cuota).
     *
     * @param  callable(): list<array<string, mixed>>  $query
     * @return list<array<string, mixed>>
     */
    private function paced(callable $query): array
    {
        $start = hrtime(true);

        try {
            return $query();
        } finally {
            Sleep::for((int) ceil((hrtime(true) - $start) / 1_000_000))->milliseconds();
        }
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

            $qid = Qid::fromEntityUri($uri);

            if ($qid === null) {
                continue;
            }

            $label = $binding['itemLabel']['value'] ?? null;
            $name = is_string($label) && trim($label) !== '' && trim($label) !== $qid ? trim($label) : null;
            $value = $binding['maxPopulation']['value'] ?? null;
            $point = self::point($binding['coords']['value'] ?? null);

            $rows[] = [
                'qid' => $qid,
                'name' => $name,
                'population' => is_numeric($value) ? (int) round((float) $value) : null,
                'in_scope' => ($binding['hasImage']['value'] ?? 'true') !== 'false'
                    && ($binding['hasEswiki']['value'] ?? 'true') !== 'false',
                'is_city' => ($binding['isCity']['value'] ?? 'false') === 'true',
                'lat' => $point['lat'] ?? null,
                'lng' => $point['lng'] ?? null,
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
        $radius = (float) config('catalog.places.duplicate_radius_km');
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

    /** @return array{lat: float, lng: float}|null las coordenadas de un punto WKT de WDQS: Point(longitud latitud) */
    private static function point(?string $wkt): ?array
    {
        return preg_match('/^Point\(([-\d.eE+]+) ([-\d.eE+]+)\)$/', trim($wkt ?? ''), $match) === 1
            ? ['lat' => (float) $match[2], 'lng' => (float) $match[1]]
            : null;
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
     * o municipio de México, salvo las excepciones de WikidataPlaceQueries) y si es instancia directa de «ciudad».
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
            foreach ($this->paced(fn () => $this->wikidata->sparql(WikidataPlaceQueries::classify($chunk))) as $binding) {
                $uri = $binding['item']['value'] ?? null;

                $qid = Qid::fromEntityUri($uri);

                if ($qid === null) {
                    continue;
                }

                $result[$qid] = [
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
        foreach ($this->wikidata->sparql(WikidataPlaceQueries::region($qid, $countryQid)) as $binding) {
            $label = $binding['regionLabel']['value'] ?? null;

            if (is_string($label) && trim($label) !== '' && ! Qid::isValid(trim($label))) {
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
     * Foto de la capital de un país cuyo P18 es un mapa; null si no hay capital, no tiene P18 o también
     * parece un mapa. Las excepciones de Wikidata se propagan.
     *
     * @param  array<string, mixed>  $entity
     */
    private function capitalPhoto(array $entity, string $qid): ?string
    {
        $capital = $this->capital($entity);
        $fileName = $capital !== null ? $this->stringValue($capital, 'P18') : null;

        if ($fileName === null || self::looksLikeMap($fileName)) {
            return null;
        }

        Log::info('Catálogo: el P18 del país es un mapa; se usa la foto de su capital.', [
            'qid' => $qid, 'capital' => $capital['id'], 'file' => $fileName,
        ]);

        return $fileName;
    }

    /**
     * Entidad de la capital de un país (primer P36), o null si no se conoce.
     *
     * @param  array<string, mixed>  $country
     * @return array<string, mixed>|null
     */
    private function capital(array $country): ?array
    {
        $capitalId = $this->entityIds($this->statements($country, 'P36'))[0] ?? null;

        return $capitalId !== null ? $this->wikidata->getEntity($capitalId) : null;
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

        return $truthyOnly ? $this->bestRanked($statements) : $statements;
    }

    /**
     * Declaraciones vigentes de una propiedad: sin las que tienen fecha de fin (P582) ni las que rechaza $keep. El rango
     * se mira después, para que una preferred descartada no oculte a las demás.
     *
     * @param  array<string, mixed>  $entity
     * @param  (callable(array<string, mixed>): bool)|null  $keep
     * @return list<array<string, mixed>>
     */
    private function currentStatements(array $entity, string $property, ?callable $keep = null): array
    {
        return $this->bestRanked(array_values(array_filter(
            $this->statements($entity, $property, truthyOnly: false),
            fn (array $statement) => ! isset($statement['qualifiers']['P582']) && ($keep === null || $keep($statement)),
        )));
    }

    /**
     * Las preferred o, si no hay ninguna, todas.
     *
     * @param  list<array<string, mixed>>  $statements
     * @return list<array<string, mixed>>
     */
    private function bestRanked(array $statements): array
    {
        $preferred = array_values(array_filter($statements, fn (array $s) => ($s['rank'] ?? 'normal') === 'preferred'));

        return $preferred !== [] ? $preferred : $statements;
    }

    /**
     * @param  list<array<string, mixed>>  $statements
     * @return list<string>
     */
    private function entityIds(array $statements): array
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

    /**
     * Primera cantidad con una unidad conocida, convertida con $units; null si no hay ninguna.
     *
     * @param  list<array<string, mixed>>  $statements
     * @param  array<string, int|float>  $units
     */
    private function quantity(array $statements, array $units): ?float
    {
        foreach ($statements as $statement) {
            $value = $statement['mainsnak']['datavalue']['value'] ?? null;
            $factor = $units[Qid::fromEntityUri($value['unit'] ?? null) ?? ''] ?? null;

            if ($factor !== null && is_numeric($value['amount'] ?? null)) {
                return $value['amount'] * $factor;
            }
        }

        return null;
    }

    /**
     * Primer gentilicio en español (P1549), que en Wikidata suele ser el masculino singular.
     *
     * @param  array<string, mixed>  $entity
     */
    private function demonym(array $entity): ?string
    {
        $spanish = fn (array $statement) => ($statement['mainsnak']['datavalue']['value']['language'] ?? null) === 'es';
        $text = $this->text($this->currentStatements($entity, 'P1549', $spanish)[0]['mainsnak']['datavalue']['value']['text'] ?? null);

        return $text !== null ? mb_strtolower($text) : null;
    }

    /**
     * Fundación (P571) con la precisión de Wikidata: «1492», «década de 1830», «siglo III», «I milenio a. C.»; null si
     * es más imprecisa.
     *
     * @param  array<string, mixed>  $entity
     */
    private function founded(array $entity): ?string
    {
        $value = $this->currentStatements($entity, 'P571')[0]['mainsnak']['datavalue']['value'] ?? null;

        // Los años antes de Cristo llevan signo negativo: -0753 es el 753 a. C.
        if (preg_match('/^([+-])0*([1-9]\d*)-/', $value['time'] ?? '', $match) !== 1) {
            return null;
        }

        $year = (int) $match[2];
        $roman = new NumberFormatter('es@numbers=roman', NumberFormatter::DECIMAL);

        $date = match ($value['precision'] ?? null) {
            9, 10, 11 => (string) $year,
            8 => 'década de '.intdiv($year, 10) * 10,
            7 => 'siglo '.$roman->format(ceil($year / 100)),
            6 => $roman->format(ceil($year / 1000)).' milenio',
            default => null,
        };

        return $date !== null && $match[1] === '-' ? "{$date} a. C." : $date;
    }

    /**
     * Etiquetas de varias entidades, sin las que no tienen. Las que no están en la caché se piden juntas.
     *
     * @param  list<string>  $qids
     * @return array<string, string> QID => etiqueta, en el orden de $qids
     */
    private function labels(array $qids): array
    {
        $key = fn (string $qid) => "catalog:wikidata:label:{$qid}";
        $fetched = $this->wikidata->labels(array_values(array_filter($qids, fn (string $qid) => Cache::missing($key($qid)))));
        $labels = [];

        foreach ($qids as $qid) {
            $labels[$qid] = SoftFail::rememberNullable($key($qid), fn () => $fetched[$qid] ?? null);
        }

        return array_filter($labels);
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

        $credit = $this->credit($info);

        if ($credit === null) {
            Log::warning('Catálogo: la foto de Commons no tiene licencia o autor; no se guarda.', ['qid' => $qid, 'file' => $fileName]);

            return [];
        }

        return [$this->image(
            CommonsClient::filePathUrl($fileName, config('catalog.places.image_width')),
            self::IMAGE_ROLE,
            $credit['license'],
            $credit['author'],
            $credit['source_url'],
        )];
    }

    /**
     * Crédito con el que se puede publicar una foto de Commons, o null si le falta la licencia o un autor obligatorio.
     *
     * @param  array{license: ?string, author: ?string, attribution_required: bool, uploader: ?string, source_url: string}  $info
     * @return array{license: string, author: ?string, source_url: string}|null
     */
    private function credit(array $info): ?array
    {
        $author = $info['author'] ?? ($info['attribution_required'] ? $info['uploader'] : null);

        if ($info['license'] === null || ($author === null && $info['attribution_required'])) {
            return null;
        }

        return ['license' => $info['license'], 'author' => $author, 'source_url' => $info['source_url']];
    }

    /**
     * Lugares de una consulta de WikidataPlaceQueries que tienen nombre y una foto publicable, en su orden. Con $near se
     * descartan los lejanos (Tokio administra islas a 1000 km) y los que no tienen coordenadas con las que comprobarlo.
     *
     * @param  array{lat: float, lng: float}|null  $near
     * @return list<array{name: string, is_world_heritage: bool, wikipedia_url: ?string, image_url: string, license: string, author: ?string, source_url: string}>
     */
    private function landmarks(string $query, ?array $near = null): array
    {
        $candidates = [];

        foreach ($this->wikidata->sparql($query, config('catalog.places.landmarks.timeout_seconds')) as $binding) {
            $name = $this->text($binding['placeLabel']['value'] ?? null);

            // Sin etiqueta en ninguno de los idiomas pedidos, WDQS devuelve el QID.
            if ($name === null || Qid::isValid($name)) {
                continue;
            }

            $point = self::point($binding['coords']['value'] ?? null);

            if ($near !== null && ($point === null
                || self::distanceKm($near['lat'], $near['lng'], $point['lat'], $point['lng']) > config('catalog.places.landmarks.radius_km'))) {
                continue;
            }

            // Un monumento y el conjunto del que forma parte pueden tener la misma foto: se queda el más conocido.
            $candidates[CommonsClient::fileNameFromUrl($binding['image']['value'])] ??= [
                'name' => $name,
                'is_world_heritage' => $binding['isWorldHeritage']['value'] === 'true',
                'wikipedia_url' => $binding['article']['value'] ?? null,
            ];
        }

        $photos = $this->commons->thumbnails(array_keys($candidates), config('catalog.places.landmarks.image_width'));
        $landmarks = [];

        foreach ($candidates as $file => $candidate) {
            $photo = $photos[$file] ?? null;
            $credit = $photo !== null ? $this->credit($photo) : null;

            if ($credit !== null) {
                $landmarks[] = [...$candidate, 'image_url' => $photo['thumb_url'], ...$credit];
            }
        }

        return array_slice($landmarks, 0, config('catalog.places.landmarks.max'));
    }
}

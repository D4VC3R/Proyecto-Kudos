<?php

namespace App\Catalog\Providers;

/** Consultas SPARQL de los destinos. Los QID que reciben ya están validados. */
final class WikidataPlaceQueries
{
    /**
     * Clases que sacan a un ítem del alcance (cualquier subclase, vía P31/P279*): condado (incluye los de EE. UU.),
     * provincia, área metropolitana y municipio de México. Wikidata los mezcla con las ciudades y son divisiones
     * administrativas, no destinos a los que viajar.
     */
    private const EXCLUDED_CITY_CLASSES = ['Q28575', 'Q34876', 'Q1907114', 'Q1952852'];

    /**
     * Clases cuyas instancias directas no se excluyen nunca: una ciudad que además es provincia o área metropolitana
     * (Berlín, Tokio, Pekín) cuelga de una clase excluida por herencia y, sin esta lista, se perdería.
     * scopeCondition() añade más excepciones (ver su docblock).
     */
    private const CITY_CLASSES = ['Q515', 'Q1549591', 'Q200250', 'Q5119'];

    /**
     * Destinos que entran siempre aunque sus clases los saquen del alcance: en Wikidata, Filadelfia (Q1345) solo es
     * «ciudad de Pensilvania» (que no desciende de «ciudad») y «ciudad-condado consolidada», que comparte con los
     * distritos de Nueva York; Halifax (Q2141) es municipio regional y área metropolitana, sin ninguna clase de ciudad.
     * Ninguna regla por clases los salva sin devolver al alcance distritos o áreas metropolitanas.
     */
    public const ALWAYS_IN_SCOPE = ['Q1345', 'Q2141'];

    public static function countries(): string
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
     * Ciudades y municipios (P31/P279*: en Wikidata muchas ciudades, como Madrid, son "municipio" y no "ciudad").
     * El orden de las condiciones es deliberado (optimizer "None"):
     * primero la población con rangeSafe (el filtro usa el índice y quedan unos miles de candidatos en todo el mundo)
     * y después el país. Empezar por wdt:P17 agota los 60 s de WDQS en EE. UU. o Alemania (millones de ítems).
     * El umbral va como decimal (300000.0): P1082 es xsd:decimal y, con un entero, Blazegraph no resuelve el rango con
     * el índice (Andorra, sin ciudades, tardaba 25 s; con el decimal, 1,4 s).
     * La exclusión de condados, provincias y áreas metropolitanas (scopeCondition) va la última, después de la
     * población y del país: así solo se evalúa sobre los pocos candidatos que quedan y no sobre todo Wikidata.
     * Las coordenadas y si el ítem es instancia directa de «ciudad» salen para detectar los duplicados.
     * Las etiquetas se piden fuera de la agregación.
     */
    public static function cities(string $countryQid): string
    {
        $min = config('catalog.places.min_city_population');
        $scope = self::scopeCondition();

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

    public static function spanishCapitals(): string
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

    /** Región de una ciudad: la división administrativa de primer nivel bajo el país, vía P131. */
    public static function region(string $qid, string $countryQid): string
    {
        return "SELECT ?region ?regionLabel WHERE { wd:{$qid} wdt:P131+ ?region . ?region wdt:P131 wd:{$countryQid} . SERVICE wikibase:label { bd:serviceParam wikibase:language \"es,mul,en\". } } LIMIT 1";
    }

    /**
     * Lugares de interés de una ciudad: los que tienen alguna protección patrimonial (P1435) o son una atracción turística,
     * hasta dos divisiones administrativas por debajo. No se miran las subclases de atracción turística (P279*) porque la
     * consulta agota el tiempo de WDQS. El mínimo de enlaces (wikibase:sitelinks, que también cuenta Commons) es bajo para
     * que las ciudades pequeñas no se queden casi vacías.
     */
    public static function cityLandmarks(string $qid): string
    {
        return self::landmarks("?place wdt:P131/wdt:P131? wd:{$qid} . { ?place wdt:P1435 [] } UNION { ?place wdt:P31 wd:Q570116 } FILTER(?links > 1)");
    }

    /**
     * Lugares Patrimonio de la Humanidad de un país.
     *
     * @param  list<string>  $countryQids  el país y los otros ítems que lo representan en P17
     */
    public static function countryLandmarks(array $countryQids): string
    {
        return self::landmarks('VALUES ?country { '.self::values($countryQids).' } ?place wdt:P17 ?country ; wdt:P1435 wd:Q9259 .');
    }

    /** Los 50 lugares con foto y con más Wikipedias que cumplen $condition: caben en una sola petición a Commons. */
    private static function landmarks(string $condition): string
    {
        return <<<SPARQL
SELECT ?place ?placeLabel ?image ?coords ?isWorldHeritage ?article WHERE {
  {
    SELECT ?place ?links (SAMPLE(?photo) AS ?image) (SAMPLE(?coord) AS ?coords) WHERE {
      ?place wdt:P18 ?photo ; wikibase:sitelinks ?links .
      {$condition}
      OPTIONAL { ?place wdt:P625 ?coord }
    }
    GROUP BY ?place ?links
    ORDER BY DESC(?links)
    LIMIT 50
  }
  BIND(EXISTS { ?place wdt:P1435 wd:Q9259 } AS ?isWorldHeritage)
  OPTIONAL { ?article schema:about ?place ; schema:isPartOf <https://es.wikipedia.org/> }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "es,mul,en". }
}
ORDER BY DESC(?links)
SPARQL;
    }

    /**
     * Si cada ítem está dentro del alcance y si es instancia directa de «ciudad».
     *
     * @param  list<string>  $qids
     */
    public static function classify(array $qids): string
    {
        $scope = self::scopeCondition();

        return 'SELECT ?item ?inScope ?isCity WHERE { VALUES ?item { '.self::values($qids)." } BIND(({$scope}) AS ?inScope) BIND(EXISTS { ?item wdt:P31 wd:Q515 } AS ?isCity) }";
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
    private static function scopeCondition(): string
    {
        $kept = self::values(self::CITY_CLASSES);
        $excluded = self::values(self::EXCLUDED_CITY_CLASSES);
        $always = self::values(self::ALWAYS_IN_SCOPE, ', ');

        return "EXISTS { ?item wdt:P31 ?keptClass . VALUES ?keptClass { {$kept} } }"
            ." || NOT EXISTS { ?item wdt:P31/wdt:P279* ?excludedClass . VALUES ?excludedClass { {$excluded} } }"
            ." || ?item IN ({$always})"
            ." || (NOT EXISTS { ?item wdt:P31 ?adminClass . ?adminClass wdt:P279* ?excludedRoot . VALUES ?excludedRoot { {$excluded} } MINUS { ?adminClass wdt:P279* wd:Q515 } }"
            ." && EXISTS { ?item wdt:P31 ?cityClass . ?cityClass wdt:P279* wd:Q515 . MINUS { ?cityClass wdt:P279* ?cityExcluded . VALUES ?cityExcluded { {$excluded} } } })";
    }

    /** @param  list<string>  $qids */
    private static function values(array $qids, string $glue = ' '): string
    {
        return implode($glue, array_map(fn (string $qid) => "wd:{$qid}", $qids));
    }
}

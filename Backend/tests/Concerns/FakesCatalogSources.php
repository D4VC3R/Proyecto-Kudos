<?php

namespace Tests\Concerns;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Respuestas simuladas de las fuentes del catálogo, con las capturas de tests/Fixtures/catalog. */
trait FakesCatalogSources
{
    use LoadsFixtures;

    protected function twitchToken(): PromiseInterface
    {
        return Http::response(['access_token' => 'token-igdb-de-prueba', 'expires_in' => 5000000, 'token_type' => 'bearer']);
    }

    /**
     * Wikidata para los juegos: cada búsqueda responde según su srsearch, y la entidad es $entity o no existe.
     *
     * @param  array<string, array<string, mixed>>  $searches
     */
    protected function wikidataSearches(array $searches = [], ?array $entity = null): Closure
    {
        return fn (Request $request) => Http::response(($request['list'] ?? null) === 'search'
            ? $searches[$request['srsearch']] ?? $this->fixture('catalog/wikidata/search-sin-resultados.json')
            : $entity ?? ['entities' => ['Q60745929' => ['id' => 'Q60745929', 'missing' => '']]]);
    }

    /**
     * Wikidata para los destinos: la entidad de cada QID, y las etiquetas con props=labels.
     *
     * @param  array<string, string>  $entities  QID => captura
     */
    protected function wikidataEntities(array $entities, string $labels = 'labels-Q29'): Closure
    {
        return function (Request $request) use ($entities, $labels) {
            $qid = $request['ids'];
            $fixture = $request['props'] === 'labels' ? $labels : $entities[$qid] ?? null;

            return Http::response($fixture !== null
                ? $this->fixture("catalog/wikidata/{$fixture}.json")
                : ['entities' => [$qid => ['id' => $qid, 'missing' => '']]]);
        };
    }

    /** Consultas SPARQL de los destinos; las ciudades de $failCountry dan siempre un error. */
    protected function sparql(?string $failCountry = null): Closure
    {
        return function (Request $request) use ($failCountry) {
            $query = $request['query'];

            // Los lugares de interés, que también usan P131 o P17: sin resultados.
            if (str_contains($query, 'wdt:P1435')) {
                return Http::response(['results' => ['bindings' => []]]);
            }

            $country = preg_match('/wdt:P17 wd:(Q\d+)/', $query, $match) === 1 ? $match[1] : null;

            if ($country !== null && $country === $failCountry) {
                return Http::response([], 500);
            }

            $fixture = match (true) {
                str_contains($query, 'wd:Q162620') => 'capitales-provincia',
                str_contains($query, 'wdt:P131') => 'region-Q2807',
                $country !== null => "ciudades-{$country}",
                default => 'paises',
            };

            return Http::response($this->fixture("catalog/wikidata/sparql-{$fixture}.json"));
        };
    }

    protected function countRequests(string $urlPart): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), $urlPart))->count();
    }

    /**
     * Requiere Log::spy() antes de la acción.
     *
     * @param  array<string, mixed>  $context  Datos que tiene que incluir el aviso
     */
    protected function assertLogged(string $message, array $context = [], string $level = 'warning', int $times = 1): void
    {
        Log::shouldHaveReceived($level)
            ->withArgs(fn (string $logged, array $data = []) => str_contains($logged, $message)
                && array_replace($data, $context) === $data)
            ->times($times);
    }
}

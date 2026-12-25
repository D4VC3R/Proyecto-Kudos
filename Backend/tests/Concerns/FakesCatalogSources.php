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

    /**
     * Las fuentes de los álbumes con la ficha de «La ley innata»; $overrides cambia o añade alguna.
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, string>  $genres  QID => etiqueta de los géneros de la entidad de Wikidata
     * @return array<string, mixed>
     */
    protected function albumSources(array $overrides = [], array $genres = ['Q83270' => 'hard rock']): array
    {
        return [
            'musicbrainz.org/ws/2/release-group/*' => Http::response($this->fixture('catalog/musicbrainz/release-group-la-ley-innata.json')),
            'api.listenbrainz.org/*' => Http::response([
                ['release_group_mbid' => '760dd50e-70a3-38b9-8491-14497d2a59a1', 'total_listen_count' => 18106, 'total_user_count' => 502],
            ]),
            'coverartarchive.org/*' => Http::response('', 307, ['Location' => 'https://archive.org/download/portada.jpg']),
            'www.wikidata.org/w/api.php*' => function (Request $request) use ($genres) {
                $entity = $this->fixture('catalog/wikidata/Q3312384-la-ley-innata.json');
                $genre = $entity['entities']['Q3312384']['claims']['P136'][0];
                $entity['entities']['Q3312384']['claims']['P136'] = array_map(
                    fn (string $qid) => array_replace_recursive($genre, ['mainsnak' => ['datavalue' => ['value' => ['id' => $qid]]]]),
                    array_keys($genres),
                );

                return Http::response(match (true) {
                    ($request['list'] ?? null) === 'search' => ['query' => ['search' => [['ns' => 0, 'title' => 'Q3312384']]]],
                    $request['props'] === 'labels' => ['entities' => array_map(fn (string $label) => ['labels' => ['es' => ['value' => $label]]], $genres)],
                    default => $entity,
                });
            },
            'es.wikipedia.org/api/rest_v1/page/summary/*' => Http::response($this->fixture('catalog/wikipedia/summary-la-ley-innata.json')),
            ...$overrides,
        ];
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

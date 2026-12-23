<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

/**
 * Cliente de Wikipedia en español (fuentes-externas §4), con el límite compartido de Wikimedia.
 */
final class WikipediaClient
{
    use UsesWikimediaQuota;

    public const REST_URL = 'https://es.wikipedia.org/api/rest_v1/page/summary/';

    public const ACTION_URL = 'https://es.wikipedia.org/w/api.php';

    public const PAGE_URL = 'https://es.wikipedia.org/wiki/';

    /**
     * Resumen en español de una entrada de Wikipedia ES, o null si no existe o no tiene texto.
     * Usa la API REST y, si falla (cualquier respuesta que no sea 2xx o un fallo de conexión), la Action API:
     * RESTBase se está deprecando (fuentes-externas §4). El título debe salir de sitelinks.eswiki.title
     * de Wikidata; nunca se adivina.
     *
     * @return array{title: string, extract: string, url: string}|null
     *
     * @throws RequestException si la Action API falla con 429/5xx persistente
     * @throws RuntimeException si la Action API devuelve un error
     */
    public function summary(string $title): ?array
    {
        $title = trim($title);

        if ($title === '') {
            return null;
        }

        try {
            $response = $this->request()->get(self::REST_URL.self::encodeTitle($title));

            if ($response->successful()) {
                return self::fromRest((array) $response->json(), $title);
            }
        } catch (ConnectionException) {
            // REST no responde tras los reintentos: se prueba la Action API.
        }

        return $this->fromActionApi($title);
    }

    /**
     * @return array{title: string, extract: string, url: string}|null
     */
    private function fromActionApi(string $title): ?array
    {
        $data = $this->mediaWiki(self::ACTION_URL, [
            'action' => 'query',
            'prop' => 'extracts|info',
            'exintro' => 1,
            'explaintext' => 1,
            'redirects' => 1,
            'inprop' => 'url',
            'formatversion' => 2,
            'titles' => $title,
        ]);

        $page = $data['query']['pages'][0] ?? null;

        if (! is_array($page) || ! empty($page['missing']) || ! empty($page['invalid'])) {
            return null;
        }

        return self::summaryArray($page['title'] ?? $title, $page['extract'] ?? null, $page['fullurl'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, extract: string, url: string}|null
     */
    private static function fromRest(array $data, string $title): ?array
    {
        return self::summaryArray($data['title'] ?? $title, $data['extract'] ?? null, $data['content_urls']['desktop']['page'] ?? null);
    }

    /**
     * @return array{title: string, extract: string, url: string}|null
     */
    private static function summaryArray(string $title, ?string $extract, ?string $url): ?array
    {
        $extract = trim((string) $extract);

        if ($extract === '') {
            return null;
        }

        return ['title' => $title, 'extract' => $extract, 'url' => $url ?: self::PAGE_URL.self::encodeTitle($title)];
    }
}

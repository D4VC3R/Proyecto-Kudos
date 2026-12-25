<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * Cliente de MusicBrainz (sin clave, fuentes-externas §4), con 1 petición cada catalog.providers.musicbrainz.per_seconds
 * segundos. Nunca se piden las etiquetas (`tags`, `genres`): son CC BY-NC-SA.
 *
 * No reintenta: sus 503 duran minutos y repetir a los pocos segundos solo gasta el límite.
 */
final class MusicBrainzClient
{
    use ThrottlesRequests;

    private const API_URL = 'https://musicbrainz.org/ws/2/release-group';

    /**
     * Álbum (release group) con sus artistas, o null si no existe. El de un identificador fusionado llega con el nuevo `id`.
     *
     * @return array<string, mixed>|null
     *
     * @throws SourceBusyException ante un 503 o un 429
     * @throws RequestException ante otro estado de error
     * @throws ConnectionException si no hay conexión
     */
    public function releaseGroup(string $mbid): ?array
    {
        $response = $this->get(self::API_URL."/{$mbid}", ['inc' => 'artist-credits']);

        return $response->notFound() ? null : (array) $response->throw()->json();
    }

    /**
     * Álbumes cuyo título o artista contiene alguna de las palabras, del más al menos parecido.
     *
     * @return list<array<string, mixed>>
     *
     * @throws SourceBusyException ante un 503 o un 429
     * @throws RequestException ante otro estado de error
     * @throws ConnectionException si no hay conexión
     */
    public function searchAlbums(string $words, int $limit): array
    {
        // La búsqueda usa la sintaxis de Lucene: sin sus símbolos y en minúsculas (AND, OR y NOT), el texto son solo palabras.
        $words = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{M}\p{N}\']+/u', ' ', $words)));

        if ($words === '') {
            return [];
        }

        return (array) $this->get(self::API_URL, [
            'query' => "(releasegroup:({$words}) OR artist:({$words})) AND primarytype:album",
            'limit' => $limit,
        ])->throw()->json('release-groups');
    }

    /** @param  array<string, mixed>  $query */
    private function get(string $url, array $query): Response
    {
        $limit = config('catalog.providers.musicbrainz');

        $response = $this->throttledRequest('catalog:musicbrainz', $limit['max_requests'], $limit['per_seconds'])
            ->retry(1, throw: false)
            ->get($url, [...$query, 'fmt' => 'json']);

        if (in_array($response->status(), [429, 503], true)) {
            throw new SourceBusyException("MusicBrainz está saturado (HTTP {$response->status()}).");
        }

        return $response;
    }
}

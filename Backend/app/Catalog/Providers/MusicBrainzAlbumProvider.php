<?php

namespace App\Catalog\Providers;

use App\Catalog\CatalogItemData;
use App\Catalog\Clients\CoverArtArchiveClient;
use App\Catalog\Clients\ListenBrainzClient;
use App\Catalog\Clients\MusicBrainzClient;
use App\Catalog\Clients\WikidataClient;
use App\Catalog\Support\SoftFail;
use App\Catalog\Support\Sources;
use App\Catalog\WikidataEntityCache;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Proveedor de álbumes. La ficha es la de MusicBrainz (external_id = MBID del release group: el álbum, no cada edición);
 * el listado y los géneros salen de Wikidata, porque las etiquetas de MusicBrainz son CC BY-NC-SA; la popularidad son los
 * oyentes de ListenBrainz, y la portada, la de Cover Art Archive. La descripción la pone el DescriptionResolver.
 *
 * Un fallo de cualquiera de las fuentes hace fallar la ficha entera y el job la reintenta: seguir sin ese dato borraría
 * en un refresco los géneros, la popularidad o la portada que el álbum ya tenía.
 */
final class MusicBrainzAlbumProvider implements CatalogProvider
{
    use NormalizesProviderPayload, ReadsWikidata;

    public const CATEGORY_SLUG = 'musica';

    public const SITE_URL = 'https://musicbrainz.org/release-group/';

    public const SEARCH_LIMIT = 10;

    /** Identificador de release group de MusicBrainz en Wikidata. */
    public const WIKIDATA_PROPERTY = 'P436';

    /** attribute_schema de la categoría. El artista va el primero: la tarjeta solo enseña dos atributos. */
    public const ATTRIBUTE_SCHEMA = [
        ['key' => 'artist', 'label' => 'Artista', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
        ['key' => 'year', 'label' => 'Año', 'type' => 'integer', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'genres', 'label' => 'Géneros', 'type' => 'tags', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => false],
    ];

    /** Tipo según los secondary-types; el primero que tenga el álbum, porque la banda sonora de un concierto lleva los dos. */
    private const KINDS = [
        'Soundtrack' => 'Banda sonora',
        'Live' => 'Directo',
        'Compilation' => 'Recopilatorio',
    ];

    private const STUDIO = 'Estudio';

    public function __construct(
        private readonly MusicBrainzClient $musicBrainz,
        private readonly ListenBrainzClient $listenBrainz,
        private readonly CoverArtArchiveClient $covers,
        private readonly WikidataClient $wikidata,
        private readonly WikidataEntityCache $entities,
    ) {}

    public function key(): string
    {
        return Sources::MUSICBRAINZ;
    }

    public function recognizes(string $externalId): bool
    {
        return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $externalId) === 1;
    }

    /**
     * Candidatos de la búsqueda (parciales: solo lo que da MusicBrainz).
     *
     * @return list<CatalogItemData>
     */
    public function search(string $query): array
    {
        return array_values(array_filter(array_map(
            fn (array $album) => $this->toData((string) ($album['id'] ?? ''), $album),
            $this->musicBrainz->searchAlbums($query, self::SEARCH_LIMIT),
        )));
    }

    /** Ficha completa, o null si no existe o no es un álbum (un sencillo o un EP). */
    public function fetch(string $externalId): ?CatalogItemData
    {
        if (! $this->recognizes($externalId)) {
            throw new InvalidArgumentException("El external_id '{$externalId}' no es de MusicBrainz (se esperaba un MBID).");
        }

        $album = $this->musicBrainz->releaseGroup($externalId);

        if ($album === null || ($album['primary-type'] ?? null) !== 'Album') {
            return null;
        }

        // Un identificador fusionado responde con el nuevo, que es el que conocen las demás fuentes. La ficha conserva el
        // pedido, porque con él está guardado el álbum.
        $mbid = $album['id'] ?? $externalId;

        $qid = SoftFail::rememberNullable(
            'catalog:wikidata:statement:'.self::WIKIDATA_PROPERTY.':'.sha1($mbid),
            fn () => $this->wikidata->findByStatement(self::WIKIDATA_PROPERTY, $mbid),
        );

        return $this->toData(
            $externalId,
            $album,
            wikidataId: $qid,
            genres: $qid !== null ? $this->genres($qid) : [],
            listeners: $this->listenBrainz->listeners([$mbid])[$mbid] ?? 0,
            coverUrl: $this->covers->frontCoverUrl($mbid),
        ) ?? throw new UnexpectedValueException("MusicBrainz devolvió un álbum sin título para '{$externalId}'.");
    }

    /**
     * Los álbumes del listado de Wikidata que superan su corte de oyentes, del más al menos escuchado. Si Wikidata enlaza
     * un álbum con dos release groups, solo entra el más escuchado.
     */
    public function fetchNew(): iterable
    {
        $albums = [];

        foreach ($this->paced(fn () => $this->wikidata->sparql(MusicBrainzAlbumQueries::albums())) as $row) {
            if ($this->recognizes($row['mbid']['value'])) {
                $albums[$row['mbid']['value']] = $row['item']['value'];
            }
        }

        $spainLatam = [];

        foreach (MusicBrainzAlbumQueries::SPAIN_LATAM as $country) {
            foreach ($this->paced(fn () => $this->wikidata->sparql(MusicBrainzAlbumQueries::albumsByArtistsFrom($country))) as $row) {
                $spainLatam[$row['item']['value']] = true;
            }
        }

        $cuts = config('catalog.albums');
        $listeners = $this->listenBrainz->listeners(array_keys($albums));
        arsort($listeners);
        $seen = [];

        foreach ($listeners as $mbid => $count) {
            $item = $albums[$mbid];
            $cut = isset($spainLatam[$item]) ? $cuts['min_listeners_spain_latam'] : $cuts['min_listeners'];

            if ($count >= $cut && ! isset($seen[$item])) {
                $seen[$item] = true;

                yield $mbid;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $album
     * @param  list<string>  $genres
     */
    private function toData(
        string $mbid,
        array $album,
        ?string $wikidataId = null,
        array $genres = [],
        int $listeners = 0,
        ?string $coverUrl = null,
    ): ?CatalogItemData {
        $title = $this->text($album['title'] ?? null);

        if ($title === null || ! $this->recognizes($mbid)) {
            return null;
        }

        $sourceUrl = self::SITE_URL.$mbid;
        $released = $album['first-release-date'] ?? null; // puede ser solo el año, o el año y el mes

        return new CatalogItemData(
            provider: Sources::MUSICBRAINZ,
            externalId: $mbid,
            categorySlug: self::CATEGORY_SLUG,
            name: $title,
            releasedAt: $this->date($released),
            attributes: $this->withoutEmpty([
                'year' => $this->positiveInt(substr((string) $released, 0, 4)),
                'genres' => $genres,
                'kind' => $this->kind($album['secondary-types'] ?? []),
                'artist' => $this->artist($album['artist-credit'] ?? []),
            ]),
            popularity: $listeners,
            wikidataId: $wikidataId,
            sourceUrl: $sourceUrl,
            images: $coverUrl !== null ? [$this->image($coverUrl, 'cover', Sources::COPYRIGHT_IMAGE_LICENSE, null, $sourceUrl)] : [],
            // MusicBrainz fusiona fichas repetidas: Wikidata pasa a la nueva y el álbum es el mismo.
            uniqueByWikidataId: true,
        );
    }

    /**
     * Null si es de otra clase (remezclas, maquetas, audiolibros…). Una mixtape es un álbum de estudio más.
     *
     * @param  list<string>  $secondaryTypes
     */
    private function kind(array $secondaryTypes): ?string
    {
        foreach (self::KINDS as $type => $kind) {
            if (in_array($type, $secondaryTypes, true)) {
                return $kind;
            }
        }

        return array_diff($secondaryTypes, ['Mixtape/Street']) === [] ? self::STUDIO : null;
    }

    /**
     * Los artistas como salen en la portada («Rosalía & Bad Bunny»).
     *
     * @param  list<array{name: string, joinphrase?: string}>  $credits
     */
    private function artist(array $credits): ?string
    {
        return $this->text(implode('', array_map(fn (array $credit) => $credit['name'].($credit['joinphrase'] ?? ''), $credits)));
    }

    /**
     * Grupos de catalog.albums.genre_groups en los que caen los géneros del álbum en Wikidata.
     *
     * @return list<string>
     */
    private function genres(string $qid): array
    {
        $entity = $this->wikidata->getEntity($qid);

        if ($entity === null) {
            return [];
        }

        // El DescriptionResolver lee la entidad de esta caché en lugar de pedirla otra vez.
        $this->entities->remember($qid, $entity);

        $labels = $this->entities->labels($this->entityIds($this->statements($entity, 'P136')));

        return array_keys(array_filter(
            config('catalog.albums.genre_groups'),
            fn (string $pattern) => preg_grep("~\b(?:{$pattern})\b~iu", $labels) !== [],
        ));
    }
}

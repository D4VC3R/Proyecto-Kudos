<?php

namespace App\Catalog;

use App\Catalog\Clients\CommonsClient;
use App\Catalog\Clients\WikimediaBusyException;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Item;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Busca en Wikimedia Commons las mejores fotos de un destino (fuentes-externas §4).
 *
 * @phpstan-import-type Photo from CommonsClient
 */
final class PlacePhotoFinder
{
    /** Lo que nunca es una foto del lugar. Se busca en el nombre del archivo y en sus categorías. */
    private const NOT_A_PHOTO = '/\b(maps?|mapas?|locators?|flags?|banderas?|coats? of arms|escudos?|insignia|seals|logos?|charts?|diagrams?|graphs?|documents?|manuscripts?|books?|stamps|banknotes|satellite|landsat|sentinel|copernicus|nasa|esa|iss|astronauts?|montages?|collages?|paintings?|drawings?|engravings?|postcards?)\b/iu';

    /**
     * Las categorías que bastan para saber que una portada no es una foto. Las demás palabras también salen en las de una
     * buena: «Buildings with flags in Slovenia», «Photos from the book …».
     */
    private const NOT_A_PHOTO_CATEGORY = '/\b(maps?|mapas?|locators?|satellite|landsat|sentinel|copernicus|nasa|esa|iss|montages?|collages?|paintings)\b/iu';

    /** Fotos del lugar que no lo enseñan: retratos, detalles, interiores, actos, transporte o imágenes antiguas. */
    private const NOT_A_VIEW = '/\b(portraits?|people|men|women|interiors?|interior|ceilings?|techos?|artesonados?|atlantes?|altars?|altarpieces?|retablos?|stained glass|details?|detalles?|doors|windows|inscriptions?|signs|plaques?|reliefs?|statues?|sculptures?|busts?|graves?|exhibitions?|sports?|football\w*|demonstrations|protests|food|cuisine|animals|mammals|birds|insects|flowers|automobiles|aircraft|locomotives|trains|trucks|ships|roads|agriculture|^reloj|train stations?|rail transport|buses|metro stations|black and white|pd-old\S*|images with (borders|watermarks)|(18\d\d|19\d\d)s? (photographs|photos)|historical images)\b/iu';

    /** Las imágenes destacadas de Commons son de cualquier tema (fauna, piezas de museo…): estas son las que enseñan el lugar. */
    private const VIEW = '/\b(landscapes?|cityscapes?|skylines?|panoram\w*|mountains|summits|volcan\w*|glaciers?|waterfalls?|lakes|rivers|coasts?|cliffs|beaches|castles?|palaces?|church(es)?|cathedrals?|monaster(y|ies)|mosques?|temples?|towers?|lighthouses?|bridges?|ruins|buildings|architecture|monuments?)\b/iu';

    private const FEATURED = 'incategory:"Featured pictures on Wikimedia Commons" filetype:bitmap';

    private const OLD_PHOTO = '/\b(1[0-8]\d\d|19[0-7]\d)\b/';

    /** Resultados por búsqueda: el máximo con el que la API da los metadatos de todos en una sola petición. */
    private const RESULTS = 50;

    /** Semejanza (0-100) entre los nombres de dos archivos a partir de la cual son tomas de lo mismo. */
    private const SAME_SHOT = 75;

    /** Parte (0-100) del nombre más corto de dos archivos que coincide al principio a partir de la cual son de lo mismo. */
    private const SAME_SUBJECT = 60;

    public function __construct(
        private readonly CommonsClient $commons,
        private readonly WikidataPlaceProvider $places,
    ) {}

    /**
     * Las mejores fotos del destino, sin su portada, las de sus lugares de interés ni las descartadas: $count como mucho.
     *
     * @return list<Photo>
     *
     * @throws WikimediaBusyException si el buscador está saturado
     */
    public function find(Item $item, int $count): array
    {
        $place = $item->getAttribute('attributes') ?? [];
        $name = $item->wikidata_id !== null && isset($place['coordinates'])
            ? Cache::remember("catalog:commons-name:{$item->wikidata_id}", self::cacheUntil(), fn () => $this->places->commonsName($item->wikidata_id))
            : null;

        if ($name === null) {
            return [];
        }

        $excluded = [
            ...array_column($item->images ?? [], 'source_url'),
            ...array_column($item->landmarks ?? [], 'source_url'),
            ...$item->discarded_photos ?? [],
        ];
        $candidates = [];
        $chosen = [];

        foreach ($this->queries($place, $name) as $queries) {
            $lists = array_map(fn (string $query, ?string $category) => collect($this->search($query, $category))
                ->whereNotIn('source_url', $excluded)
                ->sortByDesc('has_badge')
                ->values()
                ->all(), array_keys($queries), $queries);

            $candidates = [...$candidates, ...self::interleave($lists)];
            $chosen = self::choose($candidates, $count);

            if (count($chosen) === $count) {
                break;
            }
        }

        return $chosen;
    }

    /**
     * true si la portada no es una foto del lugar, sino un mapa, una bandera, una imagen de satélite… Es menos estricto que
     * isGood(): descartar una candidata buena no cuesta nada, y cambiar una portada buena, sí.
     *
     * @param  Photo  $photo
     */
    public static function isBadCover(array $photo): bool
    {
        return str_starts_with($photo['mime'], 'image/svg')
            || preg_match(self::NOT_A_PHOTO, self::title($photo)) === 1
            || preg_match(self::NOT_A_PHOTO_CATEGORY, implode(' | ', $photo['categories'])) === 1;
    }

    /**
     * Búsquedas de un destino, por turnos de mejor a peor: el siguiente solo hace falta si aún no hay bastantes fotos. Cada
     * una, con el nombre en el que tiene que terminar una categoría de la foto (ver isOf), o null si basta con la cercanía.
     *
     * @param  array<string, mixed>  $place
     * @return list<array<string, ?string>>
     */
    private function queries(array $place, string $name): array
    {
        ['lat' => $lat, 'lng' => $lng] = $place['coordinates'];
        $phrase = '"'.trim((string) preg_replace('/[\s()"]+/', ' ', $name)).'"';

        if ($place['kind'] === WikidataPlaceProvider::KIND_COUNTRY) {
            // Un círculo algo mayor que el de su superficie, porque ningún país es redondo: su categoría descarta a los vecinos.
            $radius = max(50, (int) round(sqrt(($place['area'] ?? 0) / M_PI) * 1.3));
            // Cerca sobra lo que lo distingue de sus homónimos («Georgia (country)»).
            $shortName = Str::before($name, ' (');
            $near = "nearcoord:{$radius}km,{$lat},{$lng} \"{$shortName}\"";

            return [
                ["{$near} ".self::FEATURED => $shortName],
                ["{$near} landscape filetype:bitmap" => $shortName],
                ["{$phrase} landscape filetype:bitmap" => $name],
            ];
        }

        $near = 'nearcoord:'.config('catalog.places.photos.city_radius_km')."km,{$lat},{$lng}";

        return [
            ["{$near} ".self::FEATURED => null],
            ["{$near} skyline filetype:bitmap" => null, "{$near} monument filetype:bitmap" => null],
            ["{$phrase} skyline filetype:bitmap" => $name],
        ];
    }

    /**
     * Las fotos que valen de una búsqueda.
     *
     * @return list<Photo>
     */
    private function search(string $query, ?string $category): array
    {
        return Cache::remember('catalog:commons-search:'.md5($query), self::cacheUntil(), fn () => array_values(array_filter(
            $this->commons->search($query, self::RESULTS),
            fn (array $photo) => self::isGood($photo)
                && ($category === null || self::isOf($photo, $category))
                && (! str_ends_with($query, self::FEATURED) || preg_match(self::VIEW, self::text($photo)) === 1),
        )));
    }

    /** La búsqueda siguiente falla a menudo por saturación: el reintento del job no repite lo que ya ha respondido. */
    private static function cacheUntil(): CarbonInterface
    {
        return now()->addHours(4);
    }

    /** @param  Photo  $photo */
    private static function isGood(array $photo): bool
    {
        $config = config('catalog.places.photos');
        $ratio = $photo['width'] / $photo['height'];

        return $photo['mime'] === 'image/jpeg'
            && $photo['width'] >= $config['min_width']
            && $ratio >= $config['min_ratio']
            && $ratio <= $config['max_ratio']
            && CommonsClient::publishableCredit($photo) !== null
            && preg_match(self::NOT_A_PHOTO, self::text($photo)) !== 1
            && preg_match(self::NOT_A_VIEW, self::text($photo)) !== 1
            && preg_match(self::OLD_PHOTO, $photo['file_name']) !== 1;
    }

    /**
     * true si una categoría termina en el destino: «Toledo, Spain», «Landscapes of Palau». Con que lo nombre no basta: también
     * lo hacen las de un homónimo («Madrid, Iowa»), las de otra cosa («Palau Nacional») y las de los pueblos de su provincia.
     *
     * @param  Photo  $photo
     */
    private static function isOf(array $photo, string $name): bool
    {
        return preg_match('/(^|(?<!province) (in|of) (the )?)'.preg_quote($name, '/').'$/imu', implode("\n", $photo['categories'])) === 1;
    }

    /** @param  Photo  $photo */
    private static function text(array $photo): string
    {
        return self::title($photo).' | '.implode(' | ', $photo['categories']);
    }

    /** @param  Photo  $photo */
    private static function title(array $photo): string
    {
        return str_replace('_', ' ', $photo['file_name']);
    }

    /**
     * Una foto de cada lista por turno, para alternar paisajes y monumentos.
     *
     * @param  list<list<Photo>>  $lists
     * @return list<Photo>
     */
    private static function interleave(array $lists): array
    {
        return collect($lists)
            ->flatMap(fn (array $photos, int $list) => array_map(
                fn (int $position, array $photo) => ['turn' => [$position, $list], 'photo' => $photo],
                array_keys($photos),
                $photos,
            ))
            ->sortBy('turn')
            ->pluck('photo')
            ->all();
    }

    /**
     * Las primeras, sin repetir tomas de lo mismo ni, mientras haya otras, autor.
     *
     * @param  list<Photo>  $candidates
     * @return list<Photo>
     */
    private static function choose(array $candidates, int $count): array
    {
        $chosen = [];
        $authors = [];

        foreach ([config('catalog.places.photos.max_per_author'), $count] as $maxPerAuthor) {
            foreach ($candidates as $photo) {
                $author = $photo['author'] ?? $photo['uploader'] ?? '';

                if (count($chosen) < $count
                    && ($authors[$author] ?? 0) < $maxPerAuthor
                    && ! collect($chosen)->contains(fn (array $other) => self::areSameShot($photo, $other))) {
                    $chosen[] = $photo;
                    $authors[$author] = ($authors[$author] ?? 0) + 1;
                }
            }
        }

        return $chosen;
    }

    /**
     * Las series de Commons se llaman igual salvo el número o la fecha («Toledo Skyline 01») o empiezan por el nombre del
     * mismo monumento («Pasaje de Lodares - Fachada»): solo se comparan las letras.
     *
     * @param  Photo  $photo
     * @param  Photo  $other
     */
    private static function areSameShot(array $photo, array $other): bool
    {
        $letters = fn (array $photo) => (string) preg_replace('/\P{L}/u', '', mb_strtolower(pathinfo($photo['file_name'], PATHINFO_FILENAME))) ?: $photo['file_name'];
        $names = [$letters($photo), $letters($other)];

        similar_text($names[0], $names[1], $percent);
        $prefix = strspn($names[0] ^ $names[1], "\0");

        return $percent >= self::SAME_SHOT
            // El mínimo es para que «Toledo.jpg» no descarte todo lo que empieza por «Toledo».
            || $prefix * 100 >= self::SAME_SUBJECT * max(20, min(strlen($names[0]), strlen($names[1])));
    }
}

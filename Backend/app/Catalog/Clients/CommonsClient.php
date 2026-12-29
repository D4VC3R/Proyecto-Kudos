<?php

namespace App\Catalog\Clients;

use App\Catalog\Support\Html;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente de Wikimedia Commons (fuentes-externas §4): licencia, autor y página de un archivo, con el límite
 * compartido de Wikimedia. Las fotos se descargan desde Special:FilePath (DownloadItemImagesJob).
 *
 * @phpstan-type Photo array{license: ?string, author: ?string, attribution_required: bool, uploader: ?string, source_url: string, file_name: string, large: string, thumb: string, width: int, height: int, mime: string, has_badge: bool, categories: list<string>}
 */
final class CommonsClient
{
    use UsesWikimediaQuota;

    public const API_URL = 'https://commons.wikimedia.org/w/api.php';

    public const FILE_PATH_URL = 'https://commons.wikimedia.org/wiki/Special:FilePath/';

    public const FILE_PAGE_URL = 'https://commons.wikimedia.org/wiki/File:';

    public const AUTHOR_MAX_LENGTH = 250;

    /**
     * Anchos de las fotos enlazadas. La CDN de Wikimedia solo sirve los de
     * https://www.mediawiki.org/wiki/Common_thumbnail_sizes (…, 500, 960, 1280…); con cualquier otro responde 400.
     */
    private const THUMB_WIDTH = 500;

    private const LARGE_WIDTH = 1280;

    /**
     * Licencia (LicenseShortName), autor (Artist en texto plano), si la licencia exige atribución (AttributionRequired),
     * usuario que subió el archivo y página del archivo, o null si el archivo no existe. license o author valen null
     * si Commons no los da; si no da AttributionRequired se supone que la atribución es obligatoria.
     *
     * @return array{license: ?string, author: ?string, attribution_required: bool, uploader: ?string, source_url: string}|null
     *
     * @throws RequestException ante un 429/5xx persistente
     * @throws RuntimeException si la API devuelve un error
     */
    public function imageInfo(string $fileName): ?array
    {
        $fileName = self::normalize($fileName);

        if ($fileName === '') {
            return null;
        }

        // Un archivo que no existe llega como una página sin imageinfo.
        $info = $this->queryImageInfo([$fileName])[0]['imageinfo'][0] ?? null;

        return is_array($info) ? self::credit($info, $fileName) : null;
    }

    /**
     * Lo mismo que imageInfo() de varios archivos con una sola petición (50 como mucho), más la URL de su miniatura en la
     * CDN de Wikimedia. Un original más estrecho que $thumbWidth no se amplía: la URL es la del original.
     *
     * @param  list<string>  $fileNames
     * @return array<string, array{license: ?string, author: ?string, attribution_required: bool, uploader: ?string, source_url: string, thumb_url: string}> por nombre de archivo; sin los que no existen
     *
     * @throws RequestException ante un 429/5xx persistente
     * @throws RuntimeException si la API devuelve un error
     */
    public function thumbnails(array $fileNames, int $thumbWidth): array
    {
        if ($fileNames === []) {
            return [];
        }

        $thumbnails = [];

        foreach ($this->queryImageInfo($fileNames, ['iiurlwidth' => $thumbWidth]) as $page) {
            $info = $page['imageinfo'][0] ?? null;

            if (is_string($info['thumburl'] ?? null)) {
                $fileName = self::normalize($page['title']);
                // La API añade parámetros de seguimiento (utm_…) que la CDN no necesita.
                $thumbnails[$fileName] = [...self::credit($info, $fileName), 'thumb_url' => Str::before($info['thumburl'], '?')];
            }
        }

        return $thumbnails;
    }

    /**
     * Fotos que encuentra el buscador de Commons, de más a menos relevante (50 como mucho). $query admite sus filtros:
     * `nearcoord:`, `filetype:`…
     *
     * @return list<Photo>
     *
     * @throws WikimediaBusyException si el buscador está saturado
     * @throws RequestException ante un 429/5xx persistente
     * @throws RuntimeException si la API devuelve otro error
     */
    public function search(string $query, int $limit): array
    {
        $pages = $this->queryPhotos([
            'generator' => 'search',
            'gsrsearch' => $query,
            'gsrnamespace' => 6,
            'gsrlimit' => $limit,
        ]);

        return collect($pages)->sortBy('index')->map(self::toPhoto(...))->filter()->values()->all();
    }

    /**
     * Una foto con los mismos datos que las de search(), o null si el archivo no existe.
     *
     * @return Photo|null
     *
     * @throws RequestException ante un 429/5xx persistente
     * @throws RuntimeException si la API devuelve un error
     */
    public function photo(string $fileName): ?array
    {
        $page = $this->queryPhotos(['titles' => 'File:'.self::normalize($fileName)])[0] ?? null;

        return $page !== null ? self::toPhoto($page) : null;
    }

    /**
     * @param  array<string, mixed>  $selection
     * @return list<array<string, mixed>>
     */
    private function queryPhotos(array $selection): array
    {
        return $this->queryPages([
            'iiprop' => 'extmetadata|url|user|size|mime',
            'iiextmetadatafilter' => 'LicenseShortName|Artist|AttributionRequired|Assessments|Categories',
            'iiurlwidth' => self::LARGE_WIDTH,
            ...$selection,
        ]);
    }

    /**
     * @param  array<string, mixed>  $page
     * @return Photo|null
     */
    private static function toPhoto(array $page): ?array
    {
        $info = $page['imageinfo'][0] ?? null;

        if (! is_string($info['thumburl'] ?? null)) {
            return null;
        }

        $fileName = self::normalize($page['title']);
        $large = Str::before($info['thumburl'], '?');

        return [
            ...self::credit($info, $fileName),
            'file_name' => $fileName,
            'large' => $large,
            'thumb' => str_replace('/'.self::LARGE_WIDTH.'px-', '/'.self::THUMB_WIDTH.'px-', $large),
            'width' => $info['width'],
            'height' => $info['height'],
            'mime' => $info['mime'],
            // «quality», «featured», «valued»…: los distintivos que le ha dado la comunidad.
            'has_badge' => filled($info['extmetadata']['Assessments']['value'] ?? null),
            'categories' => explode('|', $info['extmetadata']['Categories']['value'] ?? ''),
        ];
    }

    /**
     * @param  list<string>  $fileNames
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>> una página por archivo, sin orden fijo
     */
    private function queryImageInfo(array $fileNames, array $extra = []): array
    {
        return $this->queryPages([
            'iiprop' => 'extmetadata|url|user',
            'iiextmetadatafilter' => 'LicenseShortName|Artist|AttributionRequired',
            'titles' => implode('|', array_map(fn (string $fileName) => 'File:'.$fileName, $fileNames)),
            ...$extra,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function queryPages(array $query): array
    {
        $data = $this->mediaWiki(self::API_URL, ['action' => 'query', 'prop' => 'imageinfo', 'formatversion' => 2, ...$query]);

        return $data['query']['pages'] ?? [];
    }

    /**
     * Crédito con el que se puede publicar una foto de Commons, o null si le falta la licencia o un autor obligatorio. Sin
     * autor vale el usuario que la subió, y si Commons no exige atribución (dominio público) no hace falta ninguno.
     *
     * @param  array{license: ?string, author: ?string, attribution_required: bool, uploader: ?string, source_url: string}  $info
     * @return array{license: string, author: ?string, source_url: string}|null
     */
    public static function publishableCredit(array $info): ?array
    {
        $author = $info['author'] ?? ($info['attribution_required'] ? $info['uploader'] : null);

        if ($info['license'] === null || ($author === null && $info['attribution_required'])) {
            return null;
        }

        return ['license' => $info['license'], 'author' => $author, 'source_url' => $info['source_url']];
    }

    /**
     * @param  array<string, mixed>  $info
     * @return array{license: ?string, author: ?string, attribution_required: bool, uploader: ?string, source_url: string}
     */
    private static function credit(array $info, string $fileName): array
    {
        $author = Html::plainText($info['extmetadata']['Artist']['value'] ?? null);
        $uploader = Html::plainText($info['user'] ?? null);
        $url = $info['descriptionurl'] ?? null;

        return [
            'license' => Html::plainText($info['extmetadata']['LicenseShortName']['value'] ?? null),
            'author' => $author !== null ? Str::limit($author, self::AUTHOR_MAX_LENGTH) : null,
            'attribution_required' => strtolower((string) Html::plainText($info['extmetadata']['AttributionRequired']['value'] ?? null)) !== 'false',
            'uploader' => $uploader !== null ? Str::limit($uploader, self::AUTHOR_MAX_LENGTH) : null,
            'source_url' => is_string($url) && $url !== '' ? $url : self::filePageUrl($fileName),
        ];
    }

    /** URL de la foto a un ancho dado (Special:FilePath redirige a la miniatura de upload.wikimedia.org). */
    public static function filePathUrl(string $fileName, int $width): string
    {
        return self::FILE_PATH_URL.self::encodeTitle(self::normalize($fileName)).'?width='.$width;
    }

    public static function filePageUrl(string $fileName): string
    {
        return self::FILE_PAGE_URL.self::encodeTitle(self::normalize($fileName));
    }

    /** Nombre del archivo de una URL de Special:FilePath, como las que da el SPARQL de Wikidata en P18. */
    public static function fileNameFromUrl(string $url): string
    {
        return rawurldecode(Str::after($url, '/Special:FilePath/'));
    }

    /** Nombre del archivo sin el prefijo File: y sin espacios sobrantes. */
    private static function normalize(string $fileName): string
    {
        return trim((string) preg_replace('/^(File|Archivo):/i', '', trim($fileName)));
    }
}

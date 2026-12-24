<?php

namespace App\Catalog\Clients;

use App\Catalog\Support\Html;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente de Wikimedia Commons (fuentes-externas §4): licencia, autor y página de un archivo, con el límite
 * compartido de Wikimedia. Las fotos se descargan desde Special:FilePath (DownloadItemImagesJob).
 */
final class CommonsClient
{
    use UsesWikimediaQuota;

    public const API_URL = 'https://commons.wikimedia.org/w/api.php';

    public const FILE_PATH_URL = 'https://commons.wikimedia.org/wiki/Special:FilePath/';

    public const FILE_PAGE_URL = 'https://commons.wikimedia.org/wiki/File:';

    public const AUTHOR_MAX_LENGTH = 250;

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
     * @param  list<string>  $fileNames
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>> una página por archivo, sin orden fijo
     */
    private function queryImageInfo(array $fileNames, array $extra = []): array
    {
        $data = $this->mediaWiki(self::API_URL, [
            'action' => 'query',
            'prop' => 'imageinfo',
            'iiprop' => 'extmetadata|url|user',
            'iiextmetadatafilter' => 'LicenseShortName|Artist|AttributionRequired',
            'titles' => implode('|', array_map(fn (string $fileName) => 'File:'.$fileName, $fileNames)),
            'formatversion' => 2,
            ...$extra,
        ]);

        return $data['query']['pages'] ?? [];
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

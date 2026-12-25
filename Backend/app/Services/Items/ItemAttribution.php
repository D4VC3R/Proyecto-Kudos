<?php

namespace App\Services\Items;

use App\Catalog\Support\Sources;
use App\Models\Item;
use App\Models\Person;

/**
 * De dónde salen los datos, los textos y las fotos de un ítem o de una persona, para atribuirlos en su ficha.
 */
class ItemAttribution
{
    /**
     * Nombre, web y licencia de cada fuente externa para la atribución (legal/cumplimiento §1).
     * La licencia solo se indica cuando obliga a atribuir o se quiere enlazar.
     */
    private const SOURCES = [
        Sources::TMDB => ['name' => 'TMDB', 'url' => 'https://www.themoviedb.org', 'license' => null, 'license_url' => null],
        Sources::WIKIPEDIA_ES => ['name' => 'Wikipedia', 'url' => 'https://es.wikipedia.org', 'license' => 'CC BY-SA 4.0', 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.es'],
        Sources::WIKIDATA => ['name' => 'Wikidata', 'url' => 'https://www.wikidata.org', 'license' => 'CC0 1.0', 'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.es'],
        Sources::IGDB => ['name' => 'IGDB', 'url' => 'https://www.igdb.com', 'license' => null, 'license_url' => null],
        Sources::STEAM => ['name' => 'Steam', 'url' => 'https://store.steampowered.com', 'license' => null, 'license_url' => null],
        Sources::MUSICBRAINZ => ['name' => 'MusicBrainz', 'url' => 'https://musicbrainz.org', 'license' => null, 'license_url' => null],
    ];

    /**
     * Fuente principal de los datos (item_sources con is_primary), o null si el ítem no viene de ninguna (manual o heredado).
     */
    public static function dataSource(Item $item): ?array
    {
        $source = $item->relationLoaded('sources')
            ? $item->sources->firstWhere('is_primary', true)
            : $item->sources()->where('is_primary', true)->first();

        if ($source === null) {
            return null;
        }

        $known = self::SOURCES[$source->provider] ?? [];

        return [
            'name' => $known['name'] ?? $source->provider,
            'url' => $source->url ?? ($known['url'] ?? null),
        ];
    }

    /**
     * Procedencia de la descripción, o null si no hay descripción o es propia (manual).
     */
    public static function descriptionSource(Item $item): ?array
    {
        return self::textSource($item->description, $item->description_source, $item->description_url);
    }

    /** @return array{name: string, url: string} */
    public static function personSource(Person $person): array
    {
        return ['name' => self::SOURCES[Sources::TMDB]['name'], 'url' => $person->tmdbUrl()];
    }

    /**
     * Procedencia de un texto (descripción o biografía), o null si está vacío o es propio (manual).
     */
    public static function textSource(?string $text, ?string $key, ?string $url): ?array
    {
        if (blank($text) || blank($key) || $key === 'manual') {
            return null;
        }

        $known = self::SOURCES[$key] ?? [];

        return [
            'name' => $known['name'] ?? $key,
            'url' => $url ?? ($known['url'] ?? null),
            'license' => $known['license'] ?? null,
            'license_url' => $known['license_url'] ?? null,
        ];
    }

    /**
     * Enlace al texto de la licencia de una foto a partir de su nombre corto de Commons (LicenseShortName), o null si no es
     * una licencia Creative Commons reconocible (dominio público, GFDL, "© titular de derechos"…).
     */
    public static function imageLicenseUrl(mixed $license): ?string
    {
        if (! is_string($license)) {
            return null;
        }

        $license = trim($license);

        if (preg_match('/^CC0(?: 1\.0)?$/i', $license) === 1) {
            return 'https://creativecommons.org/publicdomain/zero/1.0/deed.es';
        }

        if (preg_match('/^CC (BY(?:-NC)?(?:-SA|-ND)?) (\d\.\d)(?: ([a-z]{2,3}))?$/i', $license, $matches) !== 1) {
            return null;
        }

        // Licencias adaptadas a un país (p. ej. "CC BY-SA 3.0 de") o la IGO: https://creativecommons.org/licenses/by-sa/3.0/de/
        $jurisdiction = isset($matches[3]) && $matches[3] !== '' ? strtolower($matches[3]).'/' : '';

        return 'https://creativecommons.org/licenses/'.strtolower($matches[1]).'/'.$matches[2].'/'.$jurisdiction.'deed.es';
    }
}

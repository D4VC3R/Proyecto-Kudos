<?php

namespace App\Catalog\Support;

/** Claves de las fuentes del catálogo y constantes compartidas entre proveedores. */
final class Sources
{
    /** Clave de TMDB como proveedor y fuente de imágenes. */
    public const TMDB = 'tmdb';

    /** Clave de IGDB como proveedor. */
    public const IGDB = 'igdb';

    /** Clave de Steam como fuente de ficha y descripción. */
    public const STEAM = 'steam';

    /** Clave de MusicBrainz como proveedor. */
    public const MUSICBRAINZ = 'musicbrainz';

    /** Clave de Wikidata como proveedor y fuente de descripción. */
    public const WIKIDATA = 'wikidata';

    /** Clave de Wikipedia en español como fuente de descripción. */
    public const WIKIPEDIA_ES = 'wikipedia_es';

    /** Prefijo de la página de una entidad de Wikidata; se le añade el QID. */
    public const WIKIDATA_ENTITY_URL = 'https://www.wikidata.org/wiki/';

    /** Licencia de las imágenes con derechos reservados (carteles, portadas). */
    public const COPYRIGHT_IMAGE_LICENSE = '© titular de derechos';
}

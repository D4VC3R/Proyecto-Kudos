<?php

namespace App\Catalog\Providers;

/** Consultas SPARQL de los álbumes. */
final class MusicBrainzAlbumQueries
{
    /** España y Latinoamérica: el país del artista decide qué corte de oyentes se aplica. */
    public const SPAIN_LATAM = [
        'Q29', // España
        'Q414', // Argentina
        'Q750', // Bolivia
        'Q155', // Brasil
        'Q298', // Chile
        'Q739', // Colombia
        'Q800', // Costa Rica
        'Q241', // Cuba
        'Q736', // Ecuador
        'Q792', // El Salvador
        'Q774', // Guatemala
        'Q783', // Honduras
        'Q96', // México
        'Q811', // Nicaragua
        'Q804', // Panamá
        'Q733', // Paraguay
        'Q419', // Perú
        'Q1183', // Puerto Rico
        'Q786', // República Dominicana
        'Q77', // Uruguay
        'Q717', // Venezuela
    ];

    /** Álbumes (P31 = álbum: los sencillos y los EP son otra clase) con identificador de MusicBrainz y artículo en Wikipedia ES. */
    public static function albums(): string
    {
        return <<<'SPARQL'
SELECT ?item ?mbid WHERE {
  ?item wdt:P31 wd:Q482994 ;
        wdt:P436 ?mbid .
  ?article schema:about ?item ;
           schema:isPartOf <https://es.wikipedia.org/> .
}
SPARQL;
    }

    /** Álbumes de los artistas de un país (nacionalidad o país de origen). Todos los países en una consulta agotan los 60 s de WDQS. */
    public static function albumsByArtistsFrom(string $countryQid): string
    {
        return <<<SPARQL
SELECT DISTINCT ?item WHERE {
  ?artist wdt:P27|wdt:P495 wd:{$countryQid} .
  ?item wdt:P175 ?artist ;
        wdt:P31 wd:Q482994 .
}
SPARQL;
    }
}

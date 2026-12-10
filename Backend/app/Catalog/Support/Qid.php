<?php

namespace App\Catalog\Support;

/** Identificadores de entidad de Wikidata (QID). */
final class Qid
{
    public const PATTERN = '/^Q[1-9]\d*$/';

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /** QID del final de una URI de entidad (`http://www.wikidata.org/entity/Q42`), o null si no lo es. */
    public static function fromEntityUri(mixed $uri): ?string
    {
        if (! is_string($uri) || preg_match('~/entity/(Q[1-9]\d*)$~', $uri, $match) !== 1) {
            return null;
        }

        return $match[1];
    }
}

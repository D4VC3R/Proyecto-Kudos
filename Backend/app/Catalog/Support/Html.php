<?php

namespace App\Catalog\Support;

final class Html
{
    /** Texto plano de un fragmento HTML (sin etiquetas, con las entidades decodificadas y los espacios colapsados), o null si queda vacío. */
    public static function plainText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text !== '' ? $text : null;
    }
}

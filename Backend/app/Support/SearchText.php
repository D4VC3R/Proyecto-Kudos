<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normaliza títulos y textos de búsqueda para compararlos sin tildes, mayúsculas ni signos, y con los números
 * en cifras. Se hace en PHP y no en PostgreSQL para no depender de unaccent ni de funciones propias en la base.
 */
final class SearchText
{
    /** «Un» y «una» no están: casi siempre son artículos. */
    private const NUMBERS = [
        'cero' => 0, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7,
        'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14,
        'quince' => 15, 'dieciseis' => 16, 'diecisiete' => 17, 'dieciocho' => 18, 'diecinueve' => 19, 'veinte' => 20,
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7,
        'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14,
        'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19, 'twenty' => 20,
    ];

    /** Sin la «i», que en inglés es «yo» y en los títulos casi nunca numera. */
    private const ROMANS = [
        'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6, 'vii' => 7, 'viii' => 8, 'ix' => 9, 'x' => 10,
        'xi' => 11, 'xii' => 12, 'xiii' => 13, 'xiv' => 14, 'xv' => 15, 'xvi' => 16, 'xvii' => 17, 'xviii' => 18,
        'xix' => 19, 'xx' => 20,
    ];

    /**
     * Lo que se guarda para buscar: una línea por cada forma de escribir los títulos, entre espacios. Así un patrón
     * LIKE distingue el título completo ("\n matrix \n"), su principio ("\n matr") y el de una palabra (" matr").
     */
    public static function index(?string ...$titles): string
    {
        $lines = array_unique(array_merge(...array_map(fn (?string $title) => self::variants((string) $title), array_values($titles))));

        return $lines === [] ? '' : "\n ".implode(" \n ", $lines)." \n";
    }

    /**
     * Las formas de escribir un texto, sin repetir: con los signos como espacios («spider man»), con las palabras
     * que unen los signos juntas («spiderman») y, además, con los números en cifras.
     *
     * @return list<string>
     */
    public static function variants(string $text): array
    {
        $text = Str::lower(self::withoutAccents($text));

        $spaced = self::words($text);
        $joined = self::words(preg_replace('/(?<=[\p{L}\p{N}])[^\p{L}\p{M}\p{N}\s]+(?=[\p{L}\p{N}])/u', '', $text));

        return array_values(array_unique(array_filter([$spaced, $joined, self::withDigits($joined)], 'strlen')));
    }

    /** Solo toca el alfabeto latino: Str::ascii() vaciaría un título original en japonés. */
    private static function withoutAccents(string $text): string
    {
        return preg_replace_callback('/(?:\p{Latin}\p{M}*|\p{No})+/u', fn (array $match) => Str::ascii($match[0]), $text);
    }

    private static function words(string $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $text));
    }

    private static function withDigits(string $text): string
    {
        $words = explode(' ', $text);
        foreach ($words as $position => $word) {
            // Un romano numera cuando va detrás de algo: en «X-Men» o «V de Vendetta» es una letra.
            $words[$position] = self::NUMBERS[$word] ?? ($position > 0 ? self::ROMANS[$word] ?? $word : $word);
        }

        return implode(' ', $words);
    }
}

<?php

namespace App\Support;

/**
 * Compara el texto de una búsqueda con una columna escrita por SearchText::index() y con índice GIN de trigramas.
 * Da el SQL y los valores de dos expresiones: la condición y el rango por exactitud.
 */
final class TextMatch
{
    /**
     * El parecido desde el que <<% da una fila por buena usando el índice. Lo fija la conexión (config/database.php):
     * con el 0,5 de pg_trgm, una letra cambiada en una palabra de seis ya no se encuentra.
     */
    public const INDEX_SIMILARITY = 0.4;

    /** Parecido mínimo de cada palabra. Con menos, «invasion» encontraría «evasión». */
    private const MIN_WORD_SIMILARITY = 0.5;

    /** Las longitudes a las que les basta INDEX_SIMILARITY: una errata deja en ellas menos trigramas iguales. */
    private const LENIENT_LENGTHS = [5, 6, 7];

    /**
     * Parecido mínimo del texto completo cuando alguna palabra no se parece a ninguna del título. Con menos, una
     * palabra larga en común basta: «toy story» encontraría «Love Story».
     */
    private const MIN_TEXT_SIMILARITY = 0.7;

    /**
     * Parecido mínimo del texto completo con el nombre de una persona. Con menos, entre cien mil nombres siempre hay uno:
     * «matrix» encontraría a alguien apellidado «Matrita».
     */
    private const MIN_NAME_SIMILARITY = 0.55;

    private const MIN_SIMILAR_LENGTH = 4;

    /** @var list<string> */
    private readonly array $variants;

    public function __construct(private readonly string $column, string $text)
    {
        $this->variants = SearchText::variants($text);
    }

    /** El texto no tiene letras ni números. */
    public function isEmpty(): bool
    {
        return $this->variants === [];
    }

    /**
     * Todas las palabras, en cualquier orden, o un texto parecido.
     *
     * @return array{string, list<string|float>}
     */
    public function condition(): array
    {
        [$allWords, $bindings] = $this->allWords($this->wordPattern(...));

        // En una palabra corta no se distingue una errata de otra palabra, y son las que más filas recorren
        $words = $this->wordsOf($this->variants[0]);
        if (max(array_map('mb_strlen', $words)) < self::MIN_SIMILAR_LENGTH) {
            return [$allWords, $bindings];
        }

        $similarWords = [];
        foreach ($words as $word) {
            $isLenient = in_array(mb_strlen($word), self::LENIENT_LENGTHS, true);
            [$similarWords[], $wordBindings] = $this->similar($word, $isLenient ? self::INDEX_SIMILARITY : self::MIN_WORD_SIMILARITY);
            array_push($bindings, ...$wordBindings);
        }
        [$similarText, $textBindings] = $this->similar($this->variants[0], self::MIN_TEXT_SIMILARITY);

        return [
            "({$allWords} OR (".implode(' AND ', $similarWords).") OR ({$similarText}))",
            [...$bindings, ...$textBindings],
        ];
    }

    /**
     * Todas las palabras, completas y en cualquier orden.
     *
     * @return array{string, list<string>}
     */
    public function completeWords(): array
    {
        return $this->allWords(fn (string $word) => "% {$word} %");
    }

    /**
     * Para una columna con nombres de personas: como completeWords(), pero una sola palabra tiene que ser el nombre entero
     * («Zendaya») o un apellido. Uno de menos de cuatro letras no vale: también lo son «de» o «van».
     *
     * @return array{string, list<string>}
     */
    public function fullName(): array
    {
        [$sql, $bindings] = $this->completeWords();

        $singleWords = array_filter($this->variants, fn (string $variant) => ! str_contains($variant, ' '));
        if (count($singleWords) < count($this->variants)) {
            return [$sql, $bindings];
        }

        // Delante de la primera palabra de cada línea hay un salto
        $names = array_map(
            fn (string $word) => (mb_strlen($word) < self::MIN_SIMILAR_LENGTH ? '' : "[^\n] {$word} |")."\n {$word} \n",
            $singleWords,
        );

        return ["{$this->column} ~ ?", [implode('|', $names)]];
    }

    /**
     * Para una columna con nombres de personas: un nombre a medias o con erratas.
     *
     * @return array{string, list<string|float>}
     */
    public function similarName(): array
    {
        return $this->similar($this->variants[0], self::MIN_NAME_SIMILARITY);
    }

    /** @return array{string, list<string|float>} */
    private function similar(string $text, float $minimum): array
    {
        return $minimum > self::INDEX_SIMILARITY
            ? ["? <<% {$this->column} AND strict_word_similarity(?, {$this->column}) >= ?", [$text, $text, $minimum]]
            : ["? <<% {$this->column}", [$text]];
    }

    /**
     * De más a menos exacto: 0, título idéntico; 1, empieza por el texto; 2, contiene la frase; 3, contiene todas las
     * palabras; de 4 a 5, parecido.
     *
     * @return array{string, list<string>}
     */
    public function rank(): array
    {
        [$identical, $identicalBindings] = $this->anyVariant(fn (string $variant) => "%\n {$variant} \n%");
        [$starts, $startsBindings] = $this->anyVariant(fn (string $variant) => "%\n {$variant}".$this->closing($variant).'%');
        [$phrase, $phraseBindings] = $this->anyVariant(fn (string $variant) => "% {$variant}".$this->closing($variant).'%');
        [$allWords, $wordsBindings] = $this->allWords($this->wordPattern(...));

        return [
            "CASE WHEN {$identical} THEN 0 WHEN {$starts} THEN 1 WHEN {$phrase} THEN 2 WHEN {$allWords} THEN 3
                ELSE 5 - strict_word_similarity(?, {$this->column}) END",
            [...$identicalBindings, ...$startsBindings, ...$phraseBindings, ...$wordsBindings, $this->variants[0]],
        ];
    }

    /**
     * @param  callable(string): string  $pattern
     * @return array{string, list<string>}
     */
    private function anyVariant(callable $pattern): array
    {
        return [
            '('.implode(' OR ', array_fill(0, count($this->variants), "{$this->column} LIKE ?")).')',
            array_map($pattern, $this->variants),
        ];
    }

    /**
     * @param  callable(string): string  $pattern
     * @return array{string, list<string>}
     */
    private function allWords(callable $pattern): array
    {
        $conditions = [];
        $bindings = [];
        foreach ($this->variants as $variant) {
            $words = $this->wordsOf($variant);
            $conditions[] = implode(' AND ', array_fill(0, count($words), "{$this->column} LIKE ?"));
            array_push($bindings, ...array_map($pattern, $words));
        }

        return ['(('.implode(') OR (', $conditions).'))', $bindings];
    }

    private function wordPattern(string $word): string
    {
        if ($this->isConvertedNumber($word)) {
            return "% {$word} %";
        }

        // Con una o dos letras el índice solo sirve al principio de palabra, y en medio aparecen en cualquier título
        return strlen($word) < 3 ? "% {$word}%" : "%{$word}%";
    }

    /** Lo último que se escribe puede estar a medias, salvo un número que venía en letras: «dos» no es «2001». */
    private function closing(string $variant): string
    {
        $words = $this->wordsOf($variant);

        return $this->isConvertedNumber(end($words)) ? ' ' : '';
    }

    private function isConvertedNumber(string $word): bool
    {
        return ctype_digit($word) && ! in_array($word, $this->wordsOf($this->variants[0]), true);
    }

    /** @return list<string> */
    private function wordsOf(string $variant): array
    {
        return array_values(array_unique(explode(' ', $variant)));
    }
}

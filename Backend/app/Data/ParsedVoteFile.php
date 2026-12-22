<?php

namespace App\Data;

/**
 * Valoraciones leídas de un archivo de otro servicio, sin buscar todavía los títulos.
 */
final readonly class ParsedVoteFile
{
    /**
     * @param  string  $source  VoteImport::SOURCE_*
     * @param  list<array{position: int, title: string, year: ?int, category: ?string, imdb_id: ?string, rating: float, status: string}>  $rows
     * @param  int  $scale  Nota máxima de la escala del archivo (5, 10 o 100); en los genéricos es una propuesta
     * @param  int  $total  Filas del archivo, con las descartadas
     * @param  int  $episodes  Episodios sueltos, que se descartan
     * @param  int  $invalid  Filas sin título o sin una nota válida, que se descartan
     */
    public function __construct(
        public string $source,
        public array $rows,
        public int $scale,
        public int $total,
        public int $episodes,
        public int $invalid,
    ) {}
}

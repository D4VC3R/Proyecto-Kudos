<?php

namespace App\Services\Votes;

use App\Data\ParsedVoteFile;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Lee las valoraciones de un CSV exportado de otro servicio, o del ratings.csv de un ZIP de Letterboxd.
 * El archivo no es de fiar: solo se lee como texto, nunca se descomprime en disco y ninguna celda se interpreta.
 */
class VoteFileReader
{
    private const ZIP_ENTRY = 'ratings.csv';

    private const DELIMITERS = [',', ';', "\t"];

    /** Filas de muestra cuando no se reconocen las columnas. */
    private const SAMPLE_ROWS = 3;

    /** Nombres habituales de cada columna, ya normalizados y por orden de preferencia («mi nota» antes que «nota»). */
    private const COLUMN_NAMES = [
        'title' => ['titulo', 'title', 'nombre', 'name', 'pelicula', 'movie', 'film', 'serie', 'series', 'show', 'videojuego', 'juego', 'game', 'titulo original', 'original title'],
        'year' => ['ano', 'year', 'ano de estreno', 'ano de lanzamiento', 'release year', 'fecha de estreno', 'fecha de lanzamiento', 'release date', 'estreno'],
        'category' => ['categoria', 'category', 'tipo', 'type', 'title type', 'media type', 'tipo de contenido'],
        'rating' => ['mi nota', 'tu nota', 'mi puntuacion', 'tu puntuacion', 'mi valoracion', 'my rating', 'your rating', 'my score', 'user rating', 'nota', 'puntuacion', 'valoracion', 'calificacion', 'rating', 'score', 'estrellas', 'stars'],
    ];

    private const CATEGORY_NAMES = [
        'peliculas' => ['pelicula', 'peliculas', 'movie', 'movies', 'film', 'films', 'cine', 'tv movie', 'short', 'video', 'documental', 'documentary', 'cortometraje'],
        'series' => ['serie', 'series', 'tv', 'tv series', 'tv mini series', 'tv miniseries', 'miniserie', 'tv show', 'tv shows', 'show', 'shows', 'serie de tv'],
        'videojuegos' => ['videojuego', 'videojuegos', 'juego', 'juegos', 'game', 'games', 'video game', 'video games', 'videogame', 'videogames'],
    ];

    private const EPISODE_TYPES = ['tv episode', 'podcast episode', 'episode', 'episodio'];

    /**
     * @param  array{title: int, rating: int, year?: ?int, category?: ?int}|null  $columns  Posición de cada columna elegida a mano (desde 0)
     *
     * @throws UnrecognizedColumnsException
     * @throws ValidationException
     */
    public function read(UploadedFile $file, ?array $columns = null): ParsedVoteFile
    {
        $csv = $this->toUtf8($this->contents($file));
        $firstLine = (string) strtok($csv, "\r\n");
        $delimiter = collect(self::DELIMITERS)->sortByDesc(fn (string $d) => count(str_getcsv($firstLine, $d, escape: '')))->first();

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $csv);
        rewind($stream);
        unset($csv);

        try {
            $header = array_map(trim(...), array_map(strval(...), fgetcsv($stream, null, $delimiter, escape: '') ?: []));

            [$source, $columns] = $columns === null
                ? $this->detect(array_map(self::normalize(...), $header))
                : [VoteImport::SOURCE_GENERIC, $columns];

            if (! isset($columns['title'], $columns['rating'])) {
                throw new UnrecognizedColumnsException($header, $this->sample($stream, $delimiter));
            }

            return $this->parse($stream, $delimiter, $source, $columns);
        } finally {
            fclose($stream);
        }
    }

    private function contents(UploadedFile $file): string
    {
        $contents = (string) $file->get();

        return str_starts_with($contents, "PK\x03\x04") ? $this->zipEntry($file->getRealPath()) : $contents;
    }

    /** El tamaño que declara un ZIP puede ser falso: se cuenta lo que sale al descomprimir y se corta en el límite. */
    private function zipEntry(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->reject('El archivo ZIP está dañado.');
        }

        try {
            $stream = $zip->getStream(self::ZIP_ENTRY);

            if ($stream === false) {
                $this->reject('El ZIP no contiene el archivo ratings.csv de Letterboxd.');
            }

            $maxBytes = config('kudos.imports.max_file_kb') * 1024;
            $contents = (string) @stream_get_contents($stream, $maxBytes + 1);
            fclose($stream);
        } finally {
            $zip->close();
        }

        if (strlen($contents) > $maxBytes) {
            $this->reject('El archivo ratings.csv del ZIP es demasiado grande.');
        }

        return $contents;
    }

    private function toUtf8(string $contents): string
    {
        $contents = Str::chopStart($contents, "\xEF\xBB\xBF");

        if (trim($contents) === '' || str_contains($contents, "\0")) {
            $this->reject('No se ha podido leer el archivo. Comprueba que es un CSV.');
        }

        return mb_check_encoding($contents, 'UTF-8') ? $contents : mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
    }

    /**
     * Reconoce el servicio por la cabecera y, si no es ninguno conocido, busca las columnas por su nombre.
     *
     * @param  list<string>  $header  Cabecera normalizada
     * @return array{string, array<string, int>}
     */
    private function detect(array $header): array
    {
        $positions = array_flip(array_reverse($header, true));

        if (isset($positions['const'], $positions['your rating'], $positions['title'])) {
            return [VoteImport::SOURCE_IMDB, array_filter([
                'title' => $positions['title'],
                'rating' => $positions['your rating'],
                'year' => $positions['year'] ?? null,
                'category' => $positions['title type'] ?? null,
                'imdb_id' => $positions['const'],
            ], is_int(...))];
        }

        if (isset($positions['letterboxd uri'], $positions['name'], $positions['rating'])) {
            return [VoteImport::SOURCE_LETTERBOXD, array_filter([
                'title' => $positions['name'],
                'rating' => $positions['rating'],
                'year' => $positions['year'] ?? null,
            ], is_int(...))];
        }

        $columns = [];

        foreach (self::COLUMN_NAMES as $field => $names) {
            foreach ($names as $name) {
                if (isset($positions[$name])) {
                    $columns[$field] = $positions[$name];

                    break;
                }
            }
        }

        return [VoteImport::SOURCE_GENERIC, $columns];
    }

    /**
     * @param  resource  $stream
     * @return list<list<string>>
     */
    private function sample($stream, string $delimiter): array
    {
        $sample = [];

        while (count($sample) < self::SAMPLE_ROWS && ($cells = fgetcsv($stream, null, $delimiter, escape: '')) !== false) {
            if ($cells !== [null]) {
                $sample[] = array_map(fn (?string $cell) => Str::limit(trim((string) $cell), 100), $cells);
            }
        }

        return $sample;
    }

    /**
     * @param  resource  $stream
     * @param  array<string, int|null>  $columns
     */
    private function parse($stream, string $delimiter, string $source, array $columns): ParsedVoteFile
    {
        $maxRows = config('kudos.imports.max_rows');
        $limit = match ($source) {
            VoteImport::SOURCE_LETTERBOXD => 5,
            VoteImport::SOURCE_IMDB => 10,
            default => 100,
        };
        $rows = [];
        $total = $episodes = $invalid = 0;

        while (($cells = fgetcsv($stream, null, $delimiter, escape: '')) !== false) {
            if ($cells === [null]) {
                continue;
            }

            if (++$total > $maxRows) {
                $this->reject('El archivo tiene más de '.number_format($maxRows, 0, ',', '.').' filas.');
            }

            $cell = fn (string $field) => trim((string) ($cells[$columns[$field] ?? -1] ?? ''));
            $type = self::normalize($cell('category'));
            $rating = $this->rating($cell('rating'), $limit);

            if (in_array($type, self::EPISODE_TYPES, true)) {
                $episodes++;

                continue;
            }

            if ($cell('title') === '' || $rating === null) {
                $invalid++;

                continue;
            }

            $category = $source === VoteImport::SOURCE_LETTERBOXD ? 'peliculas' : $this->category($type);
            // TMDB no tiene juegos: su identificador de IMDb no llevaría a ningún sitio.
            $imdbId = $category !== 'videojuegos' && preg_match('/^tt\d{1,15}$/', $cell('imdb_id')) ? $cell('imdb_id') : null;

            $rows[] = [
                'position' => $total,
                'title' => Str::limit($cell('title'), 255, ''),
                'year' => preg_match('/\b(1[89]|20)\d{2}\b/', $cell('year'), $match) ? (int) $match[0] : null,
                'category' => $category,
                'imdb_id' => $imdbId,
                'rating' => $rating,
                // Un libro o un disco no se buscan entre las películas: podrían coincidir con una del mismo nombre.
                'status' => $type !== '' && $category === null && $imdbId === null ? VoteImportRow::STATUS_NOT_FOUND : VoteImportRow::STATUS_PENDING,
            ];
        }

        if ($rows === []) {
            $this->reject('El archivo no tiene ninguna valoración que se pueda importar.');
        }

        $maxRating = max(array_column($rows, 'rating'));

        return new ParsedVoteFile(
            source: $source,
            rows: $rows,
            scale: $source === VoteImport::SOURCE_GENERIC
                ? collect(VoteImport::SCALES)->first(fn (int $scale) => $maxRating <= $scale)
                : $limit,
            total: $total,
            episodes: $episodes,
            invalid: $invalid,
        );
    }

    private function rating(string $value, int $limit): ?float
    {
        $value = str_replace(',', '.', $value);

        return preg_match('/^\d{1,3}(\.\d+)?$/', $value) && (float) $value <= $limit ? (float) $value : null;
    }

    private function category(string $type): ?string
    {
        foreach (self::CATEGORY_NAMES as $slug => $names) {
            if (in_array($type, $names, true)) {
                return $slug;
            }
        }

        return null;
    }

    /** Sin mayúsculas, tildes ni signos. */
    public static function normalize(string $value): string
    {
        return Str::squish(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value))));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}

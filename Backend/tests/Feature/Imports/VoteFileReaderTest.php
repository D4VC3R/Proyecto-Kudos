<?php

namespace Tests\Feature\Imports;

use App\Data\ParsedVoteFile;
use App\Services\Imports\UnrecognizedColumnsException;
use App\Services\Imports\VoteFileReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsVoteFiles;
use Tests\TestCase;

class VoteFileReaderTest extends TestCase
{
    use BuildsVoteFiles;

    private function read(UploadedFile $file, ?array $columns = null): ParsedVoteFile
    {
        return app(VoteFileReader::class)->read($file, $columns);
    }

    /** @return list<array<int, mixed>> [título, año, categoría, nota] de cada fila */
    private function summary(ParsedVoteFile $file): array
    {
        return array_map(fn (array $row) => [$row['title'], $row['year'], $row['category'], $row['rating']], $file->rows);
    }

    private function assertRejected(UploadedFile $file, string $message): void
    {
        try {
            $this->read($file);
            $this->fail('El archivo debía rechazarse.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->errors()['file'][0]);
        }
    }

    public function test_lee_la_exportacion_de_imdb_y_cuenta_aparte_los_episodios(): void
    {
        $file = $this->read($this->voteFixture('imdb.csv'));

        $this->assertSame(['imdb', 10, 4, 1, 0], [$file->source, $file->scale, $file->total, $file->episodes, $file->invalid]);
        $this->assertSame([
            ['The Matrix', 1999, 'peliculas', 9.0],
            ['Game of Thrones', 2011, 'series', 8.0],
            ['Portal', 2007, 'videojuegos', 7.0],
        ], $this->summary($file));
        // TMDB no tiene juegos: el suyo se busca por el título.
        $this->assertSame(['tt0133093', 'tt0944947', null], array_column($file->rows, 'imdb_id'));
        $this->assertSame([1, 2, 4], array_column($file->rows, 'position'));
    }

    public function test_lee_el_csv_y_el_zip_de_letterboxd(): void
    {
        $csv = (string) file_get_contents(base_path('tests/Fixtures/imports/letterboxd-ratings.csv'));

        foreach ([$this->voteFixture('letterboxd-ratings.csv'), $this->zipFile(['profile.csv' => 'x', 'deleted/ratings.csv' => 'x', 'ratings.csv' => $csv])] as $upload) {
            $file = $this->read($upload);

            $this->assertSame(['letterboxd', 5], [$file->source, $file->scale]);
            $this->assertSame([
                ['The Matrix', 1999, 'peliculas', 4.5],
                ['Crouching Tiger, Hidden Dragon', 2000, 'peliculas', 0.5],
            ], $this->summary($file));
        }
    }

    public function test_lee_un_csv_generico_en_espanol_con_punto_y_coma_en_utf8_y_en_windows_1252(): void
    {
        $utf8 = (string) file_get_contents(base_path('tests/Fixtures/imports/generico-es.csv'));

        foreach ([$utf8, "\xEF\xBB\xBF".$utf8, mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8')] as $contents) {
            $file = $this->read($this->csvFile($contents));

            $this->assertSame(['generic', 10], [$file->source, $file->scale]);
            $this->assertSame([
                ['Amélie', 2001, 'peliculas', 8.5],
                ['Juego de tronos', 2011, 'series', 10.0],
                ['Hades', 2020, 'videojuegos', 9.0],
                ['El Quijote', null, null, 7.0],
            ], $this->summary($file));
            // Un libro no se busca: podría coincidir con una película.
            $this->assertSame(['pending', 'pending', 'pending', 'not_found'], array_column($file->rows, 'status'));
        }
    }

    public function test_lee_un_csv_generico_en_ingles_con_tabuladores(): void
    {
        $file = $this->read($this->voteFixture('generico-en.tsv'));

        $this->assertSame(100, $file->scale);
        $this->assertSame([['Hades', 2020, 'videojuegos', 92.0], ['Celeste', 2018, 'videojuegos', 88.0]], $this->summary($file));
    }

    #[DataProvider('scales')]
    public function test_propone_la_escala_segun_la_nota_mas_alta(string $rating, int $scale): void
    {
        $this->assertSame($scale, $this->read($this->csvFile("titulo,nota\nMatrix,2\nHades,{$rating}\n"))->scale);
    }

    public static function scales(): array
    {
        return [['5', 5], ['5.5', 10], ['10', 10], ['11', 100]];
    }

    public function test_sin_columnas_reconocibles_las_devuelve_con_una_muestra(): void
    {
        $contents = "Obra,Veredicto\nMatrix,9\nHades,8\nAmélie,7\nPortal,6\n";

        try {
            $this->read($this->csvFile($contents));
            $this->fail('Las columnas no debían reconocerse.');
        } catch (UnrecognizedColumnsException $e) {
            $this->assertSame(['Obra', 'Veredicto'], $e->columns);
            $this->assertSame([['Matrix', '9'], ['Hades', '8'], ['Amélie', '7']], $e->sample);
        }

        $file = $this->read($this->csvFile($contents), ['title' => 0, 'rating' => 1]);

        $this->assertSame('generic', $file->source);
        $this->assertCount(4, $file->rows);
    }

    public function test_cuenta_las_filas_sin_titulo_o_sin_una_nota_valida(): void
    {
        $file = $this->read($this->csvFile("titulo,nota\nMatrix,9\n,8\nHades,\nPortal,101\nAmélie,-3\nCeleste,bien\n\n"));

        $this->assertSame([6, 5], [$file->total, $file->invalid]);
        $this->assertSame([['Matrix', null, null, 9.0]], $this->summary($file));
    }

    public function test_las_formulas_son_texto_en_el_titulo_e_invalidas_en_la_nota(): void
    {
        $file = $this->read($this->csvFile("titulo,nota\n\"=HYPERLINK(\"\"https://malo.test\"\")\",9\nMatrix,=1+1\n"));

        $this->assertSame([['=HYPERLINK("https://malo.test")', null, null, 9.0]], $this->summary($file));
        $this->assertSame(1, $file->invalid);
    }

    public function test_rechaza_los_archivos_que_no_puede_leer(): void
    {
        $this->assertRejected($this->csvFile(''), 'Comprueba que es un CSV');
        $this->assertRejected($this->csvFile("\x89PNG\r\n\x1A\n\0\0\0\rIHDR"), 'Comprueba que es un CSV');
        $this->assertRejected($this->csvFile("titulo,nota\n"), 'ninguna valoración');
        $this->assertRejected($this->csvFile("PK\x03\x04roto"), 'ZIP está dañado');
        $this->assertRejected($this->zipFile(['watched.csv' => 'x']), 'no contiene el archivo ratings.csv');
    }

    public function test_limita_las_filas_y_el_tamano_descomprimido(): void
    {
        config(['kudos.imports.max_rows' => 2, 'kudos.imports.max_file_kb' => 1]);

        $this->assertCount(2, $this->read($this->csvFile("titulo,nota\nA,1\nB,2\n"))->rows);
        $this->assertRejected($this->csvFile("titulo,nota\nA,1\nB,2\nC,3\n"), 'más de 2 filas');
        $this->assertRejected($this->zipFile(['ratings.csv' => str_repeat('a', 1025)]), 'demasiado grande');
    }
}

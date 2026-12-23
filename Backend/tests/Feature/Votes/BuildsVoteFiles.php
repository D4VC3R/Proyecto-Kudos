<?php

namespace Tests\Feature\Votes;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Archivos de valoraciones para los tests de importación: los de tests/Fixtures/imports, CSV escritos en el test y ZIP.
 */
trait BuildsVoteFiles
{
    protected function voteFixture(string $name): UploadedFile
    {
        return $this->csvFile((string) file_get_contents(base_path('tests/Fixtures/imports/'.$name)));
    }

    protected function csvFile(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('notas.csv', $contents);
    }

    /** @param  array<string, string>  $entries  Contenido de cada archivo del ZIP */
    protected function zipFile(array $entries): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('letterboxd.zip', $contents);
    }
}

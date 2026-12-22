<?php

namespace App\Http\Requests\Imports;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la subida del archivo de valoraciones. Su contenido lo comprueba VoteFileReader: el tipo MIME de un CSV
 * depende del navegador y del programa que lo exporta. `columns` son las columnas elegidas a mano, por posición desde 0.
 */
class StoreVoteImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('kudos.imports.max_file_kb', 5120)],
            'columns' => ['nullable', 'array:title,year,category,rating'],
            'columns.title' => ['required_with:columns', 'integer', 'min:0'],
            'columns.rating' => ['required_with:columns', 'integer', 'min:0', 'different:columns.title'],
            'columns.year' => ['nullable', 'integer', 'min:0'],
            'columns.category' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Elige un archivo.',
            'file.file' => 'Elige un archivo.',
            'file.uploaded' => 'No se ha podido subir el archivo. Puede que sea demasiado grande.',
            'file.max' => 'El archivo no puede superar los '.intdiv((int) config('kudos.imports.max_file_kb', 5120), 1024).' MB.',
            'columns.*' => 'Las columnas elegidas no son válidas.',
            'columns.title.required_with' => 'Elige la columna del título.',
            'columns.rating.required_with' => 'Elige la columna de la nota.',
            'columns.rating.different' => 'El título y la nota no pueden ser la misma columna.',
        ];
    }

    /** @return array<string, int|null>|null */
    public function columns(): ?array
    {
        $columns = $this->validated('columns');

        return $columns ? array_map(fn ($position) => $position === null ? null : (int) $position, $columns) : null;
    }
}

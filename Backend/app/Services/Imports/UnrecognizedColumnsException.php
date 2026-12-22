<?php

namespace App\Services\Imports;

use RuntimeException;

/**
 * El CSV no tiene columnas de título y nota reconocibles: la persona tiene que elegirlas.
 */
class UnrecognizedColumnsException extends RuntimeException
{
    /**
     * @param  list<string>  $columns  Cabecera del archivo
     * @param  list<list<string>>  $sample  Primeras filas, para la vista previa
     */
    public function __construct(public readonly array $columns, public readonly array $sample)
    {
        parent::__construct('No hemos reconocido las columnas del archivo. Elige cuáles son el título y la nota.');
    }
}

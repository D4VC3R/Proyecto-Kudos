<?php

namespace App\Models\Concerns;

use App\Support\SearchText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Modelos que se buscan con TextMatch: guardan en `search_text` sus columnas SEARCHABLE normalizadas.
 */
trait HasSearchText
{
    /** Si cambian esas columnas o si está vacío: así se rellena el de una fila creada por una versión anterior. */
    protected static function bootHasSearchText(): void
    {
        static::saving(function (Model $model) {
            $hasNoSearchText = array_key_exists('search_text', $model->getAttributes()) && $model->search_text === null;
            if ($hasNoSearchText || $model->isDirty(self::SEARCHABLE)) {
                $model->search_text = SearchText::index(...array_values($model->only(self::SEARCHABLE)));
            }
        });
    }

    /** Rellena por lotes el search_text de las filas escritas sin pasar por el modelo. No toca updated_at. */
    public static function fillMissingSearchText(): void
    {
        $model = new self;
        $table = $model->getTable();
        $idType = $model->getKeyType() === 'string' ? 'uuid' : 'bigint';

        DB::table($table)->whereNull('search_text')->select(['id', ...self::SEARCHABLE])
            ->chunkById(1000, function ($rows) use ($table, $idType) {
                $bindings = $rows->flatMap(fn ($row) => [$row->id, SearchText::index(...array_values(Arr::except((array) $row, 'id')))])->all();
                $values = implode(', ', array_fill(0, count($rows), "(?::{$idType}, ?)"));

                DB::update("UPDATE {$table} t SET search_text = v.search_text FROM (VALUES {$values}) AS v(id, search_text) WHERE t.id = v.id", $bindings);
            });
    }
}

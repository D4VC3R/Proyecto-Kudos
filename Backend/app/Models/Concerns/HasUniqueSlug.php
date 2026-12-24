<?php

namespace App\Models\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Algoritmo único de slugs para los modelos con índice único sobre `slug` (ítems, listas y personas).
 * Cada modelo lo genera en un evento de guardado, solo si está vacío.
 */
trait HasUniqueSlug
{
    /**
     * Entre calcular el slug y guardarlo, otra petición puede quedarse con él: se repite con el siguiente libre.
     * Cada intento va en su transacción (un savepoint si ya hay una abierta), porque en PostgreSQL un guardado
     * fallido deja inservible la que lo contiene. Un slug que ya venía puesto no se cambia.
     */
    public function save(array $options = [])
    {
        if (filled($this->slug)) {
            return parent::save($options);
        }

        return retry(5, function (int $attempt) use ($options) {
            if ($attempt > 1) {
                $this->slug = null;
            }

            return $this->getConnection()->transaction(fn () => parent::save($options));
        }, when: fn (Throwable $e) => $e instanceof UniqueConstraintViolationException && $e->columns === ['slug']);
    }

    /**
     * Pasa el texto a slug (máx. 200 caracteres, sin guion final); si queda vacío, usa el valor de reserva.
     */
    protected static function slugBase(string $text, string $fallback): string
    {
        $base = rtrim(mb_substr(Str::slug($text), 0, 200), '-');

        return $base === '' ? $fallback : $base;
    }

    /**
     * Devuelve la base tal cual o con un sufijo -2, -3… si ya existe.
     * Cuenta también los registros borrados (el índice único los incluye).
     */
    protected static function uniqueSlug(string $base): string
    {
        // El slug solo contiene [a-z0-9-], así que el patrón LIKE no necesita escaparse.
        $taken = static::withoutGlobalScopes()
            ->where(fn ($q) => $q->where('slug', $base)->orWhere('slug', 'like', $base.'-%'))
            ->pluck('slug')
            ->all();

        if (! in_array($base, $taken, true)) {
            return $base;
        }

        $suffix = 2;
        while (in_array($base.'-'.$suffix, $taken, true)) {
            $suffix++;
        }

        return $base.'-'.$suffix;
    }
}

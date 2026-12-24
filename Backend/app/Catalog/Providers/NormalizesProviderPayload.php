<?php

namespace App\Catalog\Providers;

/**
 * Normalización común de los payloads de los proveedores (TMDB, IGDB y Wikidata):
 * texto recortado, enteros positivos, listas de nombres, atributos sin vacíos y el array de una imagen.
 */
trait NormalizesProviderPayload
{
    /** String recortado no vacío, o null. */
    protected function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    /** Entero mayor que cero, o null (TMDB manda 0 o null cuando no conoce el valor, p. ej. runtime). */
    protected function positiveInt(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1], 'flags' => FILTER_NULL_ON_FAILURE]);
    }

    /**
     * Nombres no vacíos y sin repetir (en orden) de una lista de objetos con un campo `name`.
     *
     * @return list<string>
     */
    protected function names(mixed $list, ?int $max = null): array
    {
        $names = [];

        foreach (is_array($list) ? $list : [] as $entry) {
            $name = is_array($entry) ? $this->text($entry['name'] ?? null) : null;

            if ($name !== null && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $max !== null ? array_slice($names, 0, $max) : $names;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function withoutEmpty(array $attributes): array
    {
        return array_filter($attributes, fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /** @return array{url: string, role: string, license: string, author: ?string, source_url: ?string} */
    protected function image(string $url, string $role, string $license, ?string $author, ?string $sourceUrl): array
    {
        return [
            'url' => $url,
            'role' => $role,
            'license' => $license,
            'author' => $author,
            'source_url' => $sourceUrl,
        ];
    }

    /** Fecha 'Y-m-d' válida; TMDB manda "" cuando no hay fecha. */
    protected function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /** Ruta de una imagen en la CDN de TMDB ('/abc.jpg'), o null. */
    protected function tmdbImagePath(mixed $value): ?string
    {
        return is_string($value) && str_starts_with($value, '/') ? $value : null;
    }

    protected function isYoutubeId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{11}$/', $value) === 1;
    }
}

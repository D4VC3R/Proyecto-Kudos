<?php

namespace App\Catalog\Providers;

/**
 * Normalización común de los payloads de los proveedores (TMDB, IGDB, Wikidata y el resolver de descripciones):
 * texto recortado, listas de nombres, atributos sin vacíos y el array de una imagen.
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
}

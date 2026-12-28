<?php

namespace App\Http\Resources\Items\Concerns;

trait FormatsImages
{
    /**
     * Lo que se enseña de cada imagen de un ítem o de una propuesta. Van las dos variantes para que el frontend elija con
     * srcset según el ancho y la densidad.
     */
    protected function imageFields(mixed $image): array
    {
        return [
            'variants' => [
                'thumb' => $image['variants']['thumb'] ?? null,
                'banner' => $image['variants']['banner'] ?? null,
            ],
            'meta' => $image['meta'] ?? null,
            // «cover» es la portada de un álbum, que se enseña entera; las demás se recortan a la proporción del póster.
            'role' => $image['role'] ?? null,
            'alt' => $image['alt'] ?? null,
        ];
    }
}

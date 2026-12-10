<?php

namespace Tests\Unit\Catalog\Support;

use App\Catalog\Data\CatalogItemData;
use App\Catalog\Support\InterleavedPager;
use PHPUnit\Framework\TestCase;

class InterleavedPagerTest extends TestCase
{
    private function item(string $externalId): CatalogItemData
    {
        return new CatalogItemData(
            provider: 'test',
            externalId: $externalId,
            categorySlug: 'peliculas',
            name: $externalId,
            originalTitle: null,
            description: null,
            descriptionSource: null,
            descriptionUrl: null,
            releasedAt: null,
            attributes: [],
            popularity: 0.0,
            wikidataId: null,
            sourceUrl: null,
            images: [],
        );
    }

    /**
     * @param  array<string, list<list<string>>>  $pages  fuente => páginas => ids
     */
    private function fetchPage(array $pages, array &$calls): callable
    {
        return function (string $source, int $page) use ($pages, &$calls) {
            $calls[] = "{$source}{$page}";

            return [
                array_map(fn (string $id) => $this->item($id), $pages[$source][$page] ?? []),
                $page + 1 >= count($pages[$source]),
            ];
        };
    }

    /** @return list<string> */
    private function ids(iterable $items): array
    {
        return array_map(fn (CatalogItemData $data) => $data->externalId, iterator_to_array($items, false));
    }

    public function test_intercala_los_listados_sin_duplicados(): void
    {
        $calls = [];
        $pages = [
            'A' => [['a0'], ['a1', 'x']],
            'B' => [['b0'], ['x', 'b1']],
        ];

        $ids = $this->ids(InterleavedPager::take(['A', 'B'], $this->fetchPage($pages, $calls), 10, 5));

        $this->assertSame(['a0', 'b0', 'a1', 'x', 'b1'], $ids);
    }

    public function test_para_al_llegar_al_limite_sin_pedir_mas_paginas(): void
    {
        $calls = [];
        $pages = [
            'A' => [['a0'], ['a1'], ['a2']],
            'B' => [['b0'], ['b1'], ['b2']],
        ];

        $ids = $this->ids(InterleavedPager::take(['A', 'B'], $this->fetchPage($pages, $calls), 2, 5));

        $this->assertSame(['a0', 'b0'], $ids);
        $this->assertSame(['A0', 'B0'], $calls);
    }

    public function test_descarta_un_listado_agotado(): void
    {
        $calls = [];
        $pages = [
            'A' => [['a0']],
            'B' => [['b0'], ['b1'], ['b2']],
        ];

        $ids = $this->ids(InterleavedPager::take(['A', 'B'], $this->fetchPage($pages, $calls), 10, 5));

        $this->assertSame(['a0', 'b0', 'b1', 'b2'], $ids);
        $this->assertSame(['A0', 'B0', 'B1', 'B2'], $calls);
    }

    public function test_limite_cero_no_pide_nada(): void
    {
        $calls = [];

        $ids = $this->ids(InterleavedPager::take(['A'], $this->fetchPage(['A' => [['a0']]], $calls), 0, 5));

        $this->assertSame([], $ids);
        $this->assertSame([], $calls);
    }
}

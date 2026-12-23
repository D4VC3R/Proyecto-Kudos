<?php

namespace Tests\Unit\Catalog\Providers;

use App\Catalog\Providers\InterleavedPager;
use Illuminate\Support\LazyCollection;
use PHPUnit\Framework\TestCase;

class InterleavedPagerTest extends TestCase
{
    /**
     * @param  array<string, list<list<string>>>  $pages  fuente => páginas => ids
     */
    private function fetchPage(array $pages, array &$calls): callable
    {
        return function (string $source, int $page) use ($pages, &$calls) {
            $calls[] = "{$source}{$page}";

            return [
                $pages[$source][$page] ?? [],
                $page + 1 >= count($pages[$source]),
            ];
        };
    }

    public function test_intercala_los_listados_sin_duplicados(): void
    {
        $calls = [];
        $pages = [
            'A' => [['a0'], ['a1', 'x']],
            'B' => [['b0'], ['x', 'b1']],
        ];

        $ids = iterator_to_array(InterleavedPager::take(['A', 'B'], $this->fetchPage($pages, $calls), 5), false);

        $this->assertSame(['a0', 'b0', 'a1', 'x', 'b1'], $ids);
    }

    public function test_no_pide_mas_paginas_si_se_deja_de_recorrer(): void
    {
        $calls = [];
        $pages = [
            'A' => [['a0'], ['a1'], ['a2']],
            'B' => [['b0'], ['b1'], ['b2']],
        ];

        $fetchPage = $this->fetchPage($pages, $calls);

        $ids = LazyCollection::make(fn () => InterleavedPager::take(['A', 'B'], $fetchPage, 5))->take(2)->all();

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

        $ids = iterator_to_array(InterleavedPager::take(['A', 'B'], $this->fetchPage($pages, $calls), 5), false);

        $this->assertSame(['a0', 'b0', 'b1', 'b2'], $ids);
        $this->assertSame(['A0', 'B0', 'B1', 'B2'], $calls);
    }

    public function test_para_al_llegar_al_maximo_de_paginas(): void
    {
        $calls = [];

        $ids = iterator_to_array(InterleavedPager::take(['A'], $this->fetchPage(['A' => [['a0'], ['a1'], ['a2']]], $calls), 2), false);

        $this->assertSame(['a0', 'a1'], $ids);
        $this->assertSame(['A0', 'A1'], $calls);
    }
}

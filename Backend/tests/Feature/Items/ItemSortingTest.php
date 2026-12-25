<?php

namespace Tests\Feature\Items;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Órdenes de GET /api/items por popularidad, número de votos y estreno. El de la nota está en BayesianRankingTest.
 */
class ItemSortingTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private function names(string $query): array
    {
        return $this->getJson("/api/items?category_slug=peliculas&{$query}")->assertOk()->json('data.*.name');
    }

    #[TestWith(['popularity', 'desc', ['Alien', 'Casablanca', 'Brazil']])]
    #[TestWith(['popularity', 'asc', ['Brazil', 'Casablanca', 'Alien']])]
    #[TestWith(['votes', 'desc', ['Casablanca', 'Brazil', 'Alien']])]
    #[TestWith(['votes', 'asc', ['Alien', 'Brazil', 'Casablanca']])]
    #[TestWith(['released', 'desc', ['Brazil', 'Alien', 'Casablanca']])]
    #[TestWith(['released', 'asc', ['Casablanca', 'Alien', 'Brazil']])]
    public function test_ordena_en_los_dos_sentidos(string $sortBy, string $sortOrder, array $expected): void
    {
        $movies = $this->createCategory();
        $this->createItem($movies, ['name' => 'Alien', 'popularity' => 30, 'vote_count' => 1, 'released_at' => '1979-05-25']);
        $this->createItem($movies, ['name' => 'Brazil', 'popularity' => 10, 'vote_count' => 2, 'released_at' => '1985-02-20']);
        $this->createItem($movies, ['name' => 'Casablanca', 'popularity' => 20, 'vote_count' => 3, 'released_at' => '1942-11-26']);

        $this->assertSame($expected, $this->names("sort_by={$sortBy}&sort_order={$sortOrder}"));
    }

    #[TestWith(['asc'])]
    #[TestWith(['desc'])]
    public function test_los_titulos_sin_fecha_de_estreno_van_al_final_en_los_dos_sentidos(string $sortOrder): void
    {
        $movies = $this->createCategory();
        $this->createItem($movies, ['name' => 'Sin fecha', 'released_at' => null]);
        $this->createItem($movies, ['name' => 'Alien', 'released_at' => '1979-05-25']);

        $this->assertSame(['Alien', 'Sin fecha'], $this->names("sort_by=released&sort_order={$sortOrder}"));
    }

    #[TestWith(['popularity'])]
    #[TestWith(['votes'])]
    #[TestWith(['released'])]
    public function test_con_empates_ningun_titulo_se_repite_ni_falta_entre_paginas(string $sortBy): void
    {
        $movies = $this->createCategory();
        $ids = [];
        foreach (range(1, 5) as $number) {
            $ids[] = $this->createItem($movies, ['name' => "Título {$number}", 'popularity' => 5, 'released_at' => '2000-01-01'])->id;
        }
        rsort($ids);

        $paged = [];
        foreach ([1, 2, 3] as $page) {
            $response = $this->getJson("/api/items?category_slug=peliculas&sort_by={$sortBy}&per_page=2&page={$page}")->assertOk();
            $response->assertJsonPath('meta.has_more', $page < 3);
            $paged = [...$paged, ...$response->json('data.*.id')];
        }

        $this->assertSame($ids, $paged);
    }
}

<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class CategoryRankingTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    public function test_el_ranking_ordena_por_media_y_desempata_por_numero_de_votos(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');

        // Datos elegidos para que el orden no cambie con el ranking bayesiano (m = 5, C = 50 de fallback):
        // A y B tienen la misma media, pero A tiene más votos; C tiene menos media; D no tiene votos.
        $d = $this->createItem($peliculas, ['name' => 'D', 'vote_avg' => 0, 'vote_count' => 0]);
        $c = $this->createItem($peliculas, ['name' => 'C', 'vote_avg' => 70, 'vote_count' => 10]);
        $b = $this->createItem($peliculas, ['name' => 'B', 'vote_avg' => 90, 'vote_count' => 4]);
        $a = $this->createItem($peliculas, ['name' => 'A', 'vote_avg' => 90, 'vote_count' => 10]);

        $response = $this->getJson('/api/categories/peliculas/ranking');

        $response->assertOk()
            ->assertJsonPath('data.category.slug', 'peliculas')
            ->assertJsonStructure([
                'data' => [
                    'category' => ['id', 'name', 'slug'],
                    'ranking' => [['id', 'name', 'rating_avg', 'vote_count']],
                ],
                'meta' => ['total', 'current_page', 'last_page', 'per_page'],
            ]);

        $ids = collect($response->json('data.ranking'))->pluck('id')->all();
        $this->assertSame([$a->id, $b->id, $c->id, $d->id], $ids);
    }

    public function test_el_ranking_da_solo_la_primera_imagen_de_cada_item(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $image = fn (string $name) => ['disk' => 'public', 'variants' => ['thumb' => "$name-thumb.webp", 'banner' => "$name-banner.webp"]];
        $this->createItem($peliculas, ['vote_avg' => 90, 'vote_count' => 10, 'images' => [$image('portada'), $image('otra')]]);
        $this->createItem($peliculas, ['images' => []]);

        $this->getJson('/api/categories/peliculas/ranking')
            ->assertOk()
            ->assertJsonCount(1, 'data.ranking.0.images')
            ->assertJsonPath('data.ranking.0.images.0.variants.thumb', 'portada-thumb.webp')
            ->assertJsonPath('data.ranking.1.images', []);
    }

    public function test_el_ranking_excluye_los_items_inactivos(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');

        $a = $this->createItem($peliculas, ['name' => 'A', 'vote_avg' => 90, 'vote_count' => 10]);
        $this->createItem($peliculas, [
            'name' => 'Inactivo',
            'status' => Item::STATUS_INACTIVE,
            'vote_avg' => 100,
            'vote_count' => 50,
        ]);
        $this->createItem($series, ['name' => 'De series', 'vote_avg' => 100, 'vote_count' => 50]);

        $response = $this->getJson('/api/categories/peliculas/ranking');

        $response->assertOk()->assertJsonPath('meta.total', 1);
        $ids = collect($response->json('data.ranking'))->pluck('id')->all();
        $this->assertSame([$a->id], $ids);
    }

    public function test_el_ranking_rechaza_un_per_page_fuera_de_rango(): void
    {
        $this->createCategory('peliculas', 'Películas');

        foreach (['-1', '0', '101', 'abc'] as $perPage) {
            $this->getJson("/api/categories/peliculas/ranking?per_page={$perPage}")
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_error')
                ->assertJsonStructure(['error' => ['details' => ['per_page']]]);
        }
    }

    #[TestWith(['', 10])]
    #[TestWith(['?per_page=', 10])]
    #[TestWith(['?per_page=100', 100])]
    public function test_el_ranking_usa_10_por_pagina_por_defecto_y_acepta_hasta_100(string $query, int $perPage): void
    {
        $this->createCategory('peliculas', 'Películas');

        $this->getJson("/api/categories/peliculas/ranking{$query}")
            ->assertOk()
            ->assertJsonPath('meta.per_page', $perPage);
    }

    public function test_el_ranking_cuenta_una_sola_vez_los_items_activos_y_no_borrados(): void
    {
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $this->createItem($peliculas);
        $this->createItem($peliculas);
        $this->createItem($peliculas, ['status' => Item::STATUS_INACTIVE]);
        $this->createItem($peliculas)->delete();

        $this->countQueries(fn () => $this->getJson('/api/categories/peliculas/ranking')
            ->assertOk()
            ->assertJsonPath('data.category.items_count', 2)
            ->assertJsonPath('meta.total', 2));

        $this->assertSame(1, substr_count(implode(array_column(DB::getQueryLog(), 'query')), 'count(*)'));
    }
}

<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesLists;
use Tests\TestCase;

/**
 * Curiosidades de una categoría (GET /api/categories/{slug}/ranking/curiosities).
 */
class CategoryCuriositiesTest extends TestCase
{
    use CountsQueries, CreatesItems, CreatesLists, RefreshDatabase;

    private const URL = '/api/categories/peliculas/ranking/curiosities';

    private Category $movies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-15 12:00:00');
        config(['kudos.curiosities.month_average_min_votes' => 2, 'kudos.curiosities.divisive_min_votes' => 2]);
        $this->movies = $this->createCategory();
    }

    private function movie(string $name, array $attrs = []): Item
    {
        return $this->createItem($this->movies, ['name' => $name, ...$attrs]);
    }

    private function rate(Item $item, array $ratings, array $attrs = []): void
    {
        foreach ($ratings as $rating) {
            Vote::factory()->forItem($item)->rated($rating)->create($attrs);
        }
    }

    /** Título y valor de una curiosidad, o `null` si no sale. */
    private function winner(string $key): ?array
    {
        $curiosity = collect($this->getJson(self::URL)->assertOk()->json('data'))->firstWhere('key', $key);

        return $curiosity === null ? null : [$curiosity['item']['name'], $curiosity['value']];
    }

    public function test_da_el_titulo_con_mas_votos_con_lo_necesario_para_pintarlo_y_enlazarlo(): void
    {
        $this->movie('Alien', ['vote_count' => 3, 'vote_avg' => 90]);
        $origen = $this->movie('Origen', ['vote_count' => 8, 'vote_avg' => 60]);
        $this->createItem($this->createCategory('series', 'Series'), ['vote_count' => 20, 'vote_avg' => 90]);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'most_votes')
            ->assertJsonPath('data.0.value', 8)
            ->assertJsonPath('data.0.unit', 'ratings')
            ->assertJsonPath('data.0.category', $this->movies->only(['id', 'name', 'slug', 'icon']))
            ->assertJsonPath('data.0.item.id', $origen->id)
            ->assertJsonPath('data.0.item.name', 'Origen')
            ->assertJsonPath('data.0.item.images.0.variants.thumb', 'items/tests/imagen-thumb.webp');
    }

    public function test_da_el_mas_votado_hoy_sin_contar_lo_importado_ni_los_votos_sin_nota(): void
    {
        $this->rate($this->movie('Ayer'), [50, 50, 50], ['updated_at' => '2026-03-14 23:59:59']);
        $this->rate($this->movie('Hoy'), [50, 50], ['updated_at' => '2026-03-15 00:00:00']);
        $this->rate($this->movie('Importada'), [50, 50, 50], ['imported_at' => now()]);
        Vote::factory()->forItem($this->movie('Pendiente'))->want()->count(3)->create();

        $this->assertSame(['Hoy', 2], $this->winner('most_votes_today'));
    }

    public function test_da_el_mejor_y_el_peor_valorado_del_mes_con_un_minimo_de_votos(): void
    {
        $this->rate($this->movie('Buena'), [90, 85, 85]);
        $this->rate($this->movie('Mala'), [30, 21]);
        $this->rate($this->movie('Un voto perfecto'), [100]);
        $this->rate($this->movie('Un voto pésimo'), [0]);
        $this->rate($this->movie('Del mes pasado'), [100, 100], ['updated_at' => '2026-02-28 23:59:59']);

        $this->assertSame(['Buena', 86.7], $this->winner('best_rated_this_month'));
        $this->assertSame(['Mala', 25.5], $this->winner('worst_rated_this_month'));
    }

    public function test_con_un_solo_titulo_no_da_el_peor_valorado_del_mes(): void
    {
        $this->rate($this->movie('Única'), [90, 80]);

        $this->assertNotNull($this->winner('best_rated_this_month'));
        $this->assertNull($this->winner('worst_rated_this_month'));
    }

    public function test_da_el_que_esta_en_mas_listas_sin_contar_las_privadas_ni_las_borradas(): void
    {
        $alien = $this->movie('Alien');
        $origen = $this->movie('Origen');
        $this->addEntry(UserList::factory()->public()->create(), $alien, 1);
        $this->addEntry(UserList::factory()->editorial()->create(), $alien, 1);
        $this->addEntry(UserList::factory()->public()->create(), $origen, 1);
        $this->addEntry(UserList::factory()->create(), $origen, 1);
        $this->addEntry(UserList::factory()->public()->create(['deleted_at' => now()]), $origen, 1);

        $this->assertSame(['Alien', 2], $this->winner('in_most_lists'));
    }

    public function test_da_el_que_mas_divide_con_un_minimo_de_votos(): void
    {
        $this->rate($this->movie('Unánime'), [70, 70]);
        $this->rate($this->movie('Un solo voto'), [0]);
        $this->assertNull($this->winner('most_divisive'));

        $this->travel(1)->hours();
        $this->rate($this->movie('Divide'), [0, 100]);

        $this->assertSame(['Divide', 50], $this->winner('most_divisive'));
    }

    public function test_da_el_mas_comentado_sin_contar_ocultos_ni_borrados(): void
    {
        $alien = $this->movie('Alien');
        $origen = $this->movie('Origen');
        ItemComment::factory()->count(2)->create(['item_id' => $alien->id]);
        ItemComment::factory()->create(['item_id' => $origen->id]);
        ItemComment::factory()->create(['item_id' => $origen->id, 'is_hidden' => true]);
        ItemComment::factory()->create(['item_id' => $origen->id, 'deleted_at' => now()]);

        $this->assertSame(['Alien', 2], $this->winner('most_commented'));
    }

    public function test_a_igualdad_sale_el_mejor_situado_en_el_ranking(): void
    {
        foreach (['Peor' => 40, 'Mejor' => 90, 'Media' => 60] as $name => $average) {
            $this->rate($this->movie($name, ['vote_count' => 2, 'vote_avg' => $average]), [40, 60]);
        }

        foreach (['most_votes', 'most_votes_today', 'best_rated_this_month', 'most_divisive'] as $key) {
            $this->assertSame('Mejor', $this->winner($key)[0], $key);
        }
    }

    public function test_un_titulo_inactivo_no_sale_ni_aunque_estuviera_en_la_cache(): void
    {
        $this->movie('Inactiva', ['status' => Item::STATUS_INACTIVE, 'vote_count' => 50]);
        $alien = $this->movie('Alien', ['vote_count' => 3]);
        $this->assertSame(['Alien', 3], $this->winner('most_votes'));

        $alien->update(['status' => Item::STATUS_INACTIVE]);

        $this->assertNull($this->winner('most_votes'));
    }

    public function test_sin_datos_no_devuelve_ninguna(): void
    {
        $this->movie('Sin votos');

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_una_categoria_inactiva_responde_404(): void
    {
        $this->movies->update(['is_active' => false]);

        $this->getJson(self::URL)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_hace_las_mismas_consultas_con_pocas_y_con_muchas_curiosidades(): void
    {
        $this->movie('Alien', ['vote_count' => 1]);
        $few = $this->countColdQueries(fn () => $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data'));

        foreach ([[90, 100], [0, 100], [10, 20]] as $ratings) {
            $this->rate($this->movie('Votada'), $ratings);
        }
        $many = $this->countColdQueries(fn () => $this->getJson(self::URL)->assertOk()->assertJsonCount(5, 'data'));

        $this->assertSame($few, $many);
    }
}

<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemRelation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class ItemRelationsTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    private Category $peliculas;

    private Category $destinos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->peliculas = $this->createCategory();
        $this->destinos = $this->createCategory('destinos', 'Destinos');
    }

    private function film(?string $qid = null, array $attrs = []): Item
    {
        return $this->createItem($this->peliculas, ['wikidata_id' => $qid, ...$attrs]);
    }

    private function relate(Item $item, string $type, string ...$targets): void
    {
        foreach ($targets as $target) {
            ItemRelation::query()->insert(['item_id' => $item->id, 'type' => $type, 'target_wikidata_id' => $target]);
        }
    }

    /** @return array<string, list<string>> los IDs de los grupos que no están vacíos */
    private function relatedIds(Item $item): array
    {
        $data = $this->getJson("/api/items/{$item->id}/relations")->assertOk()->json('data');
        $this->assertSame(['set_in', 'based_on', 'inspired_by', 'adaptations', 'saga', 'set_here'], array_keys($data));

        return array_filter(array_map(fn (array $items) => array_column($items, 'id'), $data));
    }

    public function test_cada_relacion_sale_en_las_dos_fichas(): void
    {
        $paris = $this->createItem($this->destinos, ['wikidata_id' => 'Q90']);
        $original = $this->film('Q1');
        $inspiration = $this->film('Q2');
        $film = $this->film('Q3');
        // Q999 no está en el catálogo: un barrio o un libro.
        $this->relate($film, 'set_in', 'Q90', 'Q999');
        $this->relate($film, 'based_on', 'Q1', 'Q999');
        $this->relate($film, 'inspired_by', 'Q2', 'Q1');

        $this->assertEqualsCanonicalizing(['set_in', 'based_on', 'inspired_by'], array_keys($groups = $this->relatedIds($film)));
        $this->assertSame([$paris->id], $groups['set_in']);
        $this->assertSame([$original->id], $groups['based_on']);
        $this->assertEqualsCanonicalizing([$original->id, $inspiration->id], $groups['inspired_by']);
        $this->assertSame(['set_here' => [$film->id]], $this->relatedIds($paris));
        // Basada e inspirada en la misma obra: una sola vez.
        $this->assertSame(['adaptations' => [$film->id]], $this->relatedIds($original));
        $this->assertSame(['adaptations' => [$film->id]], $this->relatedIds($inspiration));
    }

    public function test_la_saga_son_los_demas_items_con_el_mismo_qid_por_orden_de_estreno(): void
    {
        $third = $this->film(attrs: ['released_at' => '2003-12-17']);
        $first = $this->film(attrs: ['released_at' => '2001-12-19']);
        $second = $this->film(attrs: ['released_at' => '2002-12-18']);
        foreach ([$first, $second, $third] as $film) {
            // Comparten la saga y la subsaga.
            $this->relate($film, 'saga', 'Q10', 'Q11');
        }
        $this->relate($this->film(), 'saga', 'Q12');

        $this->assertSame(['saga' => [$first->id, $third->id]], $this->relatedIds($second));
    }

    public function test_la_relacion_aparece_cuando_el_otro_item_llega_al_catalogo(): void
    {
        $film = $this->film();
        $this->relate($film, 'based_on', 'Q1');
        $this->assertSame([], $this->relatedIds($film));

        $original = $this->film('Q1');

        $this->assertSame(['based_on' => [$original->id]], $this->relatedIds($film));
    }

    public function test_no_salen_los_ocultos(): void
    {
        $paris = $this->createItem($this->destinos, ['wikidata_id' => 'Q90']);
        $inactiveCategory = $this->createCategory('series', 'Series', ['is_active' => false]);
        $hidden = [
            $this->film(attrs: ['status' => Item::STATUS_INACTIVE]),
            $this->createItem($inactiveCategory),
            $deleted = $this->film(),
        ];
        foreach ($hidden as $item) {
            $this->relate($item, 'set_in', 'Q90');
        }
        $deleted->delete();

        $this->assertSame([], $this->relatedIds($paris));
    }

    public function test_un_item_sin_wikidata_id_no_tiene_relaciones(): void
    {
        $this->relate($this->film(), 'set_in', 'Q90');

        $this->assertSame([], $this->relatedIds($this->film()));
    }

    public function test_cada_grupo_tiene_como_mucho_24_items_y_solo_se_consultan_los_que_tienen_algo(): void
    {
        $this->actingAsUser();
        $paris = $this->createItem($this->destinos, ['wikidata_id' => 'Q90']);
        $url = "/api/items/{$paris->id}/relations";
        $best = $this->film(attrs: ['bayes_score' => 90]);
        $this->relate($best, 'set_in', 'Q90');
        $this->relate($best, 'based_on', 'Q90');
        $this->postJson('/api/votes', ['item_id' => $best->id, 'type' => 'vote', 'rating' => 80])->assertCreated();
        $few = $this->countColdQueries(fn () => $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.set_here'));

        foreach (range(1, 25) as $ignored) {
            $this->relate($this->film(attrs: ['bayes_score' => 50]), 'set_in', 'Q90');
        }
        $many = $this->countColdQueries(fn () => $this->getJson($url)->assertOk()
            ->assertJsonCount(24, 'data.set_here')
            ->assertJsonPath('data.set_here.0.id', $best->id)
            ->assertJsonPath('data.set_here.0.category.slug', 'peliculas')
            ->assertJsonPath('data.set_here.0.user_vote.rating', 80));

        $film = $this->film();
        $none = $this->countColdQueries(fn () => $this->getJson("/api/items/{$film->id}/relations")->assertOk()->assertJsonCount(0, 'data.set_here'));

        // El ítem, su categoría, sus relaciones y las que apuntan a él; y si las hay, los dos grupos que tienen algo (también
        // `adaptations`) y las categorías y los votos de todos a la vez.
        $this->assertSame([8, 8, 4], [$few, $many, $none]);
    }
}

<?php

namespace Tests\Feature\Catalog;

use App\Jobs\Catalog\SyncItemRelationsJob;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemRelation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesCatalogSources;
use Tests\TestCase;
use Throwable;

class SyncRelationsCommandTest extends TestCase
{
    use CreatesItems, FakesCatalogSources, RefreshDatabase;

    private Category $peliculas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->peliculas = $this->createCategory();
    }

    private function item(?string $qid): Item
    {
        return $this->createItem($this->peliculas, ['wikidata_id' => $qid]);
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $statements  ítem, propiedad y valor */
    private function fakeWikidata(array $statements): void
    {
        $uri = fn (string $value) => ['type' => 'uri', 'value' => $value];

        Http::fake(['query.wikidata.org/sparql*' => Http::response(['results' => ['bindings' => array_map(fn (array $statement) => [
            'item' => $uri("http://www.wikidata.org/entity/{$statement[0]}"),
            'property' => $uri("http://www.wikidata.org/prop/direct/{$statement[1]}"),
            'value' => str_starts_with($statement[2], 'Q')
                ? $uri("http://www.wikidata.org/entity/{$statement[2]}")
                : ['type' => 'bnode', 'value' => $statement[2]],
        ], $statements)]])]);
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function relations(): array
    {
        return ItemRelation::query()->orderBy('target_wikidata_id')->get()
            ->map(fn (ItemRelation $relation) => [$relation->item_id, $relation->type, $relation->target_wikidata_id])
            ->all();
    }

    public function test_encola_en_lotes_de_50_los_items_con_wikidata_id(): void
    {
        foreach (range(1, 51) as $number) {
            $this->item("Q{$number}");
        }
        $without = $this->item(null);
        Queue::fake();

        $this->artisan('catalog:sync-relations')->assertSuccessful();

        Queue::assertPushedOn('catalog', SyncItemRelationsJob::class);
        $batches = Queue::pushed(SyncItemRelationsJob::class)->pluck('itemIds');
        $this->assertSame([50, 1], $batches->map(fn (array $ids) => count($ids))->all());
        $this->assertNotContains($without->id, $batches->flatten());
    }

    public function test_guarda_las_tres_propiedades_de_un_lote_con_una_sola_peticion(): void
    {
        $film = $this->item('Q100');
        $game = $this->item('Q200');
        $this->fakeWikidata([
            ['Q100', 'P840', 'Q1'],
            ['Q100', 'P144', 'Q2'],
            ['Q200', 'P179', 'Q3'],
            ['Q200', 'P840', 't1234'],
        ]);

        $this->artisan('catalog:sync-relations')->assertSuccessful();

        $this->assertSame([
            [$film->id, 'set_in', 'Q1'],
            [$film->id, 'based_on', 'Q2'],
            [$game->id, 'saga', 'Q3'],
        ], $this->relations());
        Http::assertSentCount(1);
    }

    public function test_no_guarda_las_relaciones_excluidas_en_la_configuracion_y_borra_las_que_habia(): void
    {
        config(['discovery.relations.excluded_targets' => ['Q1'], 'discovery.relations.excluded_pairs' => ['Q100' => ['Q2']]]);
        $film = $this->item('Q100');
        $other = $this->item('Q200');
        ItemRelation::query()->insert([
            ['item_id' => $film->id, 'type' => 'saga', 'target_wikidata_id' => 'Q1'],
            ['item_id' => $film->id, 'type' => 'based_on', 'target_wikidata_id' => 'Q2'],
        ]);
        $this->fakeWikidata([
            ['Q100', 'P179', 'Q1'],
            ['Q100', 'P144', 'Q2'],
            ['Q100', 'P144', 'Q3'],
            ['Q200', 'P179', 'Q1'],
            ['Q200', 'P144', 'Q2'],
        ]);

        $this->artisan('catalog:sync-relations')->assertSuccessful();

        // El par excluido es solo el de esa ficha; el destino excluido, el de todas.
        $this->assertSame([[$other->id, 'based_on', 'Q2'], [$film->id, 'based_on', 'Q3']], $this->relations());
    }

    public function test_borra_las_relaciones_que_ya_no_estan_en_wikidata_solo_de_los_items_del_lote(): void
    {
        $item = $this->item('Q100');
        $other = $this->item('Q200');
        ItemRelation::query()->insert([
            ['item_id' => $item->id, 'type' => 'based_on', 'target_wikidata_id' => 'Q1'],
            ['item_id' => $item->id, 'type' => 'set_in', 'target_wikidata_id' => 'Q2'],
            ['item_id' => $other->id, 'type' => 'set_in', 'target_wikidata_id' => 'Q3'],
        ]);
        $this->fakeWikidata([['Q100', 'P144', 'Q1']]);

        SyncItemRelationsJob::dispatchSync([$item->id]);

        $this->assertSame([[$item->id, 'based_on', 'Q1'], [$other->id, 'set_in', 'Q3']], $this->relations());
    }

    /** @return array<string, array{0: string, 1: int, 2: class-string<Throwable>}> */
    public static function failures(): array
    {
        return [
            'error' => ['', 500, RequestException::class],
            // WDQS ya ha enviado el 200 cuando agota su tiempo.
            'respuesta cortada' => ['{"results": {"bindings": [ java.util.concurrent.TimeoutException', 200, RuntimeException::class],
        ];
    }

    #[DataProvider('failures')]
    public function test_si_wikidata_falla_el_lote_conserva_sus_relaciones(string $body, int $status, string $exception): void
    {
        Sleep::fake();
        $item = $this->item('Q100');
        ItemRelation::query()->insert(['item_id' => $item->id, 'type' => 'set_in', 'target_wikidata_id' => 'Q1']);
        Http::fake(['query.wikidata.org/sparql*' => Http::response($body, $status)]);

        $this->assertThrows(fn () => SyncItemRelationsJob::dispatchSync([$item->id]), $exception);

        $this->assertSame([[$item->id, 'set_in', 'Q1']], $this->relations());
    }
}

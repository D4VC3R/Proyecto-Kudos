<?php

namespace Tests\Feature\Items;

use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * La migración que une las propuestas ya aceptadas con el título que salió de ellas.
 */
class AddItemIdToProposalsMigrationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_une_las_aceptadas_con_su_titulo_solo_si_no_hay_duda(): void
    {
        $migration = require database_path('migrations/2026_12_25_000001_add_item_id_to_proposals_table.php');
        $migration->down();

        $films = $this->createCategory();
        $series = $this->createCategory('series', 'Series');
        $ana = User::factory()->create();
        $by = fn (string $name) => ['name' => $name, 'creator_id' => $ana->id, 'category_id' => $films->id];
        $accepted = fn (string $name) => Proposal::factory()->accepted()->create($by($name))->id;

        $expected = [$accepted('Akira') => $this->createItem($films, $by('Akira'))->id];

        // De otra persona y de otra categoría
        $expected[$accepted('Alien')] = null;
        $this->createItem($films, ['name' => 'Alien']);
        $this->createItem($series, [...$by('Alien'), 'category_id' => $series->id]);

        // Dos títulos posibles, aunque uno esté borrado
        $expected[$accepted('Dune')] = null;
        $this->createItem($films, $by('Dune'));
        $this->createItem($films, $by('Dune'))->delete();

        // Dos propuestas para un solo título
        $expected[$accepted('Heat')] = null;
        $expected[$accepted('Heat')] = null;
        $this->createItem($films, $by('Heat'));

        // Sin aceptar
        $expected[Proposal::factory()->create($by('Tron'))->id] = null;
        $this->createItem($films, $by('Tron'));

        $migration->up();

        $this->assertEquals($expected, Proposal::pluck('item_id', 'id')->all());
    }
}

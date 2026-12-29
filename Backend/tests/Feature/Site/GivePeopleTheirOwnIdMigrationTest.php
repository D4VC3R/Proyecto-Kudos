<?php

namespace Tests\Feature\Site;

use App\Models\Item;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesPeople;
use Tests\TestCase;

/**
 * La migración que separa el id de las personas del de TMDB, y la que quita después su disparador temporal.
 */
class GivePeopleTheirOwnIdMigrationTest extends TestCase
{
    use CreatesItems, CreatesPeople, RefreshDatabase;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->item = $this->createItem($this->createCategory());
    }

    private function migration(string $name = '000002_give_people_their_own_id'): object
    {
        return require database_path("migrations/2026_12_29_{$name}.php");
    }

    public function test_la_vuelta_atras_recupera_el_id_de_tmdb_y_la_ida_conserva_personas_y_creditos(): void
    {
        $this->createPerson(6384, [$this->item], ['slug' => 'keanu-reeves']);
        $credits = fn () => DB::table('item_credits')->get(['item_id', 'person_id', 'role', 'position'])->toArray();
        $dropTrigger = $this->migration('000005_drop_people_tmdb_source_trigger');

        $dropTrigger->down();
        $this->migration()->down();

        $this->assertSame(['keanu-reeves' => 6384], DB::table('people')->pluck('id', 'slug')->all());
        $before = $credits();
        $this->assertSame([6384], array_column($before, 'person_id'));

        $this->migration()->up();
        $dropTrigger->up();

        $this->assertDatabaseMissing('pg_proc', ['proname' => 'add_tmdb_source_to_person']);
        $this->assertEquals($before, $credits());
        $person = Person::query()->sole();
        $this->assertSame([6384, 'keanu-reeves', '6384'], [$person->id, $person->slug, $person->tmdbId()]);
        $this->assertTrue(str()->isUuid($person->uuid));
    }
}

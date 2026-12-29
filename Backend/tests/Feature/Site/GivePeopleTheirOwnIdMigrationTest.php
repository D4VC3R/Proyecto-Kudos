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
 * La migración que separa el id de las personas del de TMDB, y su convivencia con la versión anterior de la aplicación.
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

    private function migration(): object
    {
        return require database_path('migrations/2026_12_29_000002_give_people_their_own_id.php');
    }

    /** Guarda a una persona y su papel como la versión anterior: con el ID de TMDB como clave. */
    private function importLikePreviousVersion(int $tmdbId): void
    {
        DB::table('people')->upsert(
            [['id' => $tmdbId, 'name' => 'Keanu Reeves', 'last_synced_at' => now()]],
            ['id'],
            ['name', 'last_synced_at'],
        );
        DB::table('item_credits')->upsert(
            [['item_id' => $this->item->id, 'person_id' => $tmdbId, 'role' => 'cast']],
            ['item_id', 'person_id', 'role'],
        );
    }

    public function test_la_vuelta_atras_recupera_el_id_de_tmdb_y_la_ida_conserva_personas_y_creditos(): void
    {
        $this->createPerson(6384, [$this->item], ['slug' => 'keanu-reeves']);
        $credits = fn () => DB::table('item_credits')->get(['item_id', 'person_id', 'role', 'position'])->toArray();

        $this->migration()->down();

        $this->assertSame(['keanu-reeves' => 6384], DB::table('people')->pluck('id', 'slug')->all());
        $before = $credits();
        $this->assertSame([6384], array_column($before, 'person_id'));

        $this->migration()->up();

        $this->assertEquals($before, $credits());
        $person = Person::query()->sole();
        $this->assertSame([6384, 'keanu-reeves', '6384'], [$person->id, $person->slug, $person->tmdbId()]);
        $this->assertTrue(str()->isUuid($person->uuid));
    }

    public function test_una_persona_que_guarda_la_version_anterior_recibe_su_fuente(): void
    {
        $this->importLikePreviousVersion(6384);
        $this->importLikePreviousVersion(6384);

        $this->assertSame('6384', Person::query()->sole()->tmdbId());
    }

    public function test_si_la_version_anterior_guarda_a_quien_ya_tenia_id_propio_no_queda_duplicada(): void
    {
        $other = $this->createItem($this->item->category);
        $this->createPerson(6384, [$other]);

        $this->importLikePreviousVersion(6384);

        $person = Person::query()->sole();
        $this->assertSame([6384, '6384'], [$person->id, $person->tmdbId()]);
        $this->assertEqualsCanonicalizing([$this->item->id, $other->id], $person->credits()->pluck('item_id')->all());
    }
}

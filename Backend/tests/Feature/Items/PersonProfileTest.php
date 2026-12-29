<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesPeople;
use Tests\TestCase;

class PersonProfileTest extends TestCase
{
    use CountsQueries, CreatesItems, CreatesPeople, RefreshDatabase;

    private Category $peliculas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->peliculas = $this->createCategory();
    }

    /** @return list<Item> */
    private function items(int $count): array
    {
        return array_map(fn () => $this->createItem($this->peliculas), range(1, $count));
    }

    public function test_devuelve_los_datos_de_la_persona_y_su_atribucion(): void
    {
        $this->createPerson(287, $this->items(2), [
            'name' => 'Brad Pitt',
            'slug' => 'brad-pitt',
            'photo_path' => '/brad.jpg',
            'biography' => 'William Bradley Pitt es un actor estadounidense.',
            'biography_source' => 'wikipedia_es',
            'biography_url' => 'https://es.wikipedia.org/wiki/Brad_Pitt',
            'birthday' => '1963-12-18',
            'place_of_birth' => 'Shawnee, Oklahoma, USA',
        ]);

        $data = $this->getJson('/api/people/brad-pitt')->assertOk()->json('data');

        unset($data['filmography']);
        $this->assertSame([
            'slug' => 'brad-pitt',
            'name' => 'Brad Pitt',
            'photo' => [
                'thumb' => 'https://image.tmdb.org/t/p/w185/brad.jpg',
                'large' => 'https://image.tmdb.org/t/p/h632/brad.jpg',
            ],
            'birthday' => '1963-12-18',
            'deathday' => null,
            'place_of_birth' => 'Shawnee, Oklahoma, USA',
            'biography' => 'William Bradley Pitt es un actor estadounidense.',
            'attribution' => [
                'data_source' => ['name' => 'TMDB', 'url' => 'https://www.themoviedb.org/person/287'],
                'biography_source' => [
                    'name' => 'Wikipedia',
                    'url' => 'https://es.wikipedia.org/wiki/Brad_Pitt',
                    'license' => 'CC BY-SA 4.0',
                    'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.es',
                ],
            ],
        ], $data);
    }

    public function test_la_filmografia_va_por_papel_de_la_mas_reciente_a_la_mas_antigua_y_sin_ocultos(): void
    {
        $old = $this->createItem($this->peliculas, ['released_at' => '1999-03-31']);
        $new = $this->createItem($this->peliculas, ['released_at' => '2021-12-22']);
        $undated = $this->createItem($this->peliculas, ['released_at' => null]);
        $hidden = $this->createItem($this->peliculas, ['status' => Item::STATUS_INACTIVE]);
        $person = $this->createPerson(1, [$undated, $old, $hidden, $new]);
        $this->addCredit($old, $person, 'director', position: null);
        $this->actingAsUser();
        $this->postJson('/api/votes', ['item_id' => $new->id, 'type' => 'vote', 'rating' => 80])->assertCreated();

        $filmography = $this->getJson('/api/people/persona-1')->assertOk()->json('data.filmography');

        $this->assertSame([$new->id, $old->id, $undated->id], array_column($filmography['cast'], 'id'));
        $this->assertSame([$old->id], array_column($filmography['director'], 'id'));
        $this->assertSame([], $filmography['creator']);
        $this->assertSame('peliculas', $filmography['cast'][0]['category']['slug']);
        $this->assertEquals(80, $filmography['cast'][0]['user_vote']['rating']);
    }

    public function test_sin_ficha_da_404(): void
    {
        [$a, $b] = $this->items(2);
        $hidden = $this->createItem($this->peliculas, ['status' => Item::STATUS_INACTIVE]);
        $this->createPerson(1, [$a, $b], ['profile_synced_at' => null]);
        $this->createPerson(2, [$a, $hidden]);

        foreach (['persona-1', 'persona-2', 'no-existe'] as $slug) {
            $this->getJson("/api/people/{$slug}")->assertNotFound();
        }
    }

    public function test_el_detalle_del_item_lleva_sus_personas_con_slug_solo_si_tienen_ficha(): void
    {
        [$item, $other] = $this->items(2);
        $linked = $this->createPerson(1, [$other], ['photo_path' => '/uno.jpg']);
        $this->addCredit($item, $linked, position: 1, character: 'Neo');
        $this->addCredit($item, $linked, 'director');
        $this->addCredit($item, $unlinked = $this->createPerson(2), character: 'Trinity');
        // Sale de los créditos de la persona, no del reparto del ítem.
        $this->addCredit($item, $this->createPerson(3), position: null);
        [$linkedId, $unlinkedId] = [$linked->fresh()->uuid, $unlinked->fresh()->uuid];
        $photo = ['thumb' => 'https://image.tmdb.org/t/p/w185/uno.jpg', 'large' => 'https://image.tmdb.org/t/p/h632/uno.jpg'];

        $this->getJson("/api/items/{$item->id}")->assertOk()->assertJsonPath('data.people', [
            ['id' => $linkedId, 'name' => 'Persona 1', 'slug' => 'persona-1', 'role' => 'director', 'character' => null, 'photo' => $photo],
            ['id' => $unlinkedId, 'name' => 'Persona 2', 'slug' => null, 'role' => 'cast', 'character' => 'Trinity', 'photo' => null],
            ['id' => $linkedId, 'name' => 'Persona 1', 'slug' => 'persona-1', 'role' => 'cast', 'character' => 'Neo', 'photo' => $photo],
        ]);
        $this->getJson('/api/items')->assertOk()->assertJsonMissingPath('data.0.people');
    }

    public function test_la_ficha_de_una_persona_hace_siempre_las_mismas_consultas(): void
    {
        $this->createPerson(1, $this->items(2));
        $this->createPerson(2, $this->items(12));

        foreach ([1 => 2, 2 => 12] as $id => $titles) {
            $queries = $this->countColdQueries(
                fn () => $this->getJson("/api/people/persona-{$id}")->assertOk()->assertJsonCount($titles, 'data.filmography.cast')
            );
            // Persona, su fuente, créditos, ítems y categorías.
            $this->assertSame(5, $queries);
        }
    }

    public function test_el_detalle_del_item_hace_las_mismas_consultas_con_pocas_y_con_muchas_personas(): void
    {
        [$item, $other] = $this->items(2);
        $url = "/api/items/{$item->id}";
        $this->createPerson(1, [$item, $other]);
        $few = $this->countColdQueries(fn () => $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.people'));

        foreach (range(2, 10) as $id) {
            $this->createPerson($id, [$item, $other]);
        }
        $many = $this->countColdQueries(fn () => $this->getJson($url)->assertOk()->assertJsonCount(10, 'data.people'));

        $this->assertSame([10, 10], [$few, $many]);
    }
}

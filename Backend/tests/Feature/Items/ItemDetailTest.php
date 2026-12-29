<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class ItemDetailTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_el_detalle_incluye_el_voto_del_usuario_autenticado(): void
    {
        $item = $this->createItem($this->createCategory());
        $this->actingAsUser();

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 80])
            ->assertCreated()
            ->json('data.id');

        $response = $this->getJson("/api/items/{$item->id}");

        $response->assertOk()
            ->assertJsonPath('data.user_vote.id', $voteId)
            ->assertJsonPath('data.user_vote.type', 'vote');
        $this->assertEquals(80, $response->json('data.user_vote.rating'));
        $this->assertNotNull($response->json('data.user_vote.voted_at'));
    }

    public function test_el_detalle_incluye_la_galeria_y_el_trailer_y_los_listados_no(): void
    {
        $category = $this->createCategory();
        $gallery = [['thumb' => 'https://image.tmdb.org/t/p/w780/a.jpg', 'large' => 'https://image.tmdb.org/t/p/w1280/a.jpg']];
        $trailer = ['youtube_id' => 'Zd8Jw1Z_j4w', 'name' => 'Tráiler', 'language' => 'es'];
        $item = $this->createItem($category, ['gallery' => $gallery, 'trailer' => $trailer]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');
        $this->assertEquals($gallery, $data['gallery']);
        $this->assertEquals($trailer, $data['trailer']);

        $this->getJson('/api/items')->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonPath('data.0.has_gallery', true)
            ->assertJsonMissingPath('data.0.gallery')
            ->assertJsonMissingPath('data.0.trailer');
    }

    public function test_las_fotos_de_commons_de_la_galeria_llevan_su_credito(): void
    {
        $photo = [
            'thumb' => 'https://upload.wikimedia.org/a/500px-a.jpg',
            'large' => 'https://upload.wikimedia.org/a/1280px-a.jpg',
            'license' => 'CC BY-SA 4.0',
            'author' => 'Ana Autora',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:A.jpg',
        ];
        $item = $this->createItem($this->createCategory(), ['gallery' => [$photo]]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');

        $this->assertEquals([[...$photo, 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.es']], $data['gallery']);
    }

    public function test_sin_galeria_ni_trailer_el_detalle_lleva_una_lista_vacia_y_null(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->getJson("/api/items/{$item->id}")->assertOk()
            ->assertJsonPath('data.gallery', [])
            ->assertJsonPath('data.has_gallery', false)
            ->assertJsonPath('data.trailer', null);
    }

    public function test_el_detalle_incluye_los_lugares_de_interes_y_los_listados_no(): void
    {
        $landmark = [
            'name' => 'Museo del Prado',
            'is_world_heritage' => true,
            'wikipedia_url' => 'https://es.wikipedia.org/wiki/Museo_del_Prado',
            'image_url' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/Prado.jpg/960px-Prado.jpg',
            'license' => 'CC BY-SA 4.0',
            'author' => 'Ejemplo',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Prado.jpg',
        ];
        $item = $this->createItem($this->createCategory(), ['landmarks' => [$landmark]]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');
        $this->assertEquals([[...$landmark, 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.es']], $data['landmarks']);

        $this->getJson('/api/items')->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonMissingPath('data.0.landmarks');
    }

    public function test_sin_lugares_de_interes_el_detalle_lleva_una_lista_vacia(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->getJson("/api/items/{$item->id}")->assertOk()->assertJsonPath('data.landmarks', []);
    }

    public function test_el_detalle_incluye_donde_verla_y_los_listados_no(): void
    {
        $platforms = [
            'link' => 'https://www.themoviedb.org/movie/603-matrix/watch?locale=ES',
            'subscription' => [],
            'free' => [],
            'rent' => [['id' => 2, 'name' => 'Apple TV', 'logo_url' => 'https://image.tmdb.org/t/p/w92/apple.jpg']],
            'buy' => [],
        ];
        $item = $this->createItem($this->createCategory(), ['watch_providers' => $platforms]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');
        $this->assertEquals($platforms, $data['watch_providers']);

        $this->getJson('/api/items')->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonMissingPath('data.0.watch_providers');
    }

    public function test_sin_plataformas_el_detalle_lleva_null(): void
    {
        $item = $this->createItem($this->createCategory(), ['watch_providers' => []]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');
        $this->assertArrayHasKey('watch_providers', $data);
        $this->assertNull($data['watch_providers']);
    }

    public function test_el_detalle_incluye_el_clima_y_los_listados_no(): void
    {
        $climate = [
            'temperatures' => [-3.8, 4.7, 7.9, 11.2, 15.7, 21.8, 25.3, 24.8, 20, 14.1, 7.6, 4.4],
            'precipitation' => [37.5, 38.7, 48.1, 52.2, 42.5, 21.6, 8.7, 13.6, 24.3, 65.7, 53.7, 0],
            'period' => '2001-2025',
            'version' => 'v2.10.2',
            'accessed_on' => '2026-12-24',
        ];
        $item = $this->createItem($this->createCategory(), ['climate' => $climate, 'climate_synced_at' => null]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');
        $this->assertEquals($climate, $data['climate']);

        $this->getJson('/api/items')->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonMissingPath('data.0.climate');
    }

    public function test_sin_clima_el_detalle_lleva_null(): void
    {
        $item = $this->createItem($this->createCategory(), ['climate_synced_at' => now()]);

        $data = $this->getJson("/api/items/{$item->id}")->assertOk()->json('data');
        $this->assertArrayHasKey('climate', $data);
        $this->assertNull($data['climate']);
    }

    public function test_los_paises_de_produccion_llevan_a_su_destino_por_qid(): void
    {
        $places = $this->createCategory('destinos', 'Destinos');
        $china = $this->createItem($places, ['name' => 'República Popular China', 'wikidata_id' => 'Q148']);
        $spain = $this->createItem($places, ['name' => 'España', 'wikidata_id' => 'Q29']);
        // El estado de EE. UU. y la ciudad se llaman igual que un país.
        $this->createItem($places, ['name' => 'Georgia', 'wikidata_id' => 'Q1428']);
        $this->createItem($places, ['name' => 'Luxemburgo', 'wikidata_id' => 'Q1842']);
        $this->createItem($places, ['name' => 'Francia', 'wikidata_id' => 'Q142', 'status' => Item::STATUS_INACTIVE]);
        $film = $this->createItem($this->createCategory(), [
            'attributes' => ['countries' => ['España', 'China', 'Georgia', 'Luxemburgo', 'Francia', 'Italia']],
        ]);

        $data = $this->getJson("/api/items/{$film->id}")->assertOk()->json('data');

        $this->assertEqualsCanonicalizing([
            ['country' => 'España', 'id' => $spain->id, 'category' => ['slug' => 'destinos']],
            ['country' => 'China', 'id' => $china->id, 'category' => ['slug' => 'destinos']],
        ], $data['production_places']);
        $this->assertSame(['España', 'China', 'Georgia', 'Luxemburgo', 'Francia', 'Italia'], $data['attributes']['countries']);
        $this->getJson("/api/items/{$film->id}/relations")->assertOk()->assertJsonPath('data.set_in', []);
    }

    public function test_las_consultas_de_la_ficha_no_crecen_con_los_paises(): void
    {
        $places = $this->createCategory('destinos', 'Destinos');
        foreach (['Q29', 'Q142', 'Q30'] as $qid) {
            $this->createItem($places, ['wikidata_id' => $qid]);
        }
        $films = $this->createCategory();
        $countQueries = function (array $countries) use ($films): int {
            $film = $this->createItem($films, ['attributes' => ['countries' => $countries]]);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->getJson("/api/items/{$film->id}")->assertOk()->assertJsonCount(count($countries), 'data.production_places');

            return count(DB::getQueryLog());
        };

        $this->assertSame($countQueries(['España']), $countQueries(['España', 'Francia', 'Estados Unidos']));
    }
}

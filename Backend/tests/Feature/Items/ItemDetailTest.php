<?php

namespace Tests\Feature\Items;

use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_sin_galeria_ni_trailer_el_detalle_lleva_una_lista_vacia_y_null(): void
    {
        $item = $this->createItem($this->createCategory());

        $this->getJson("/api/items/{$item->id}")->assertOk()
            ->assertJsonPath('data.gallery', [])
            ->assertJsonPath('data.has_gallery', false)
            ->assertJsonPath('data.trailer', null);
    }
}

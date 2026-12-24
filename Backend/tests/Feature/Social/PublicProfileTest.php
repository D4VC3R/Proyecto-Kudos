<?php

namespace Tests\Feature\Social;

use App\Models\Item;
use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Perfil público: GET /api/users/{username}.
 */
class PublicProfileTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private function profileUser(bool $public = true, string $username = 'ana_99'): User
    {
        return User::factory()
            ->publicProfile(['is_public' => $public, 'biography' => 'Cinéfila', 'city' => 'Madrid'])
            ->create(['username' => $username]);
    }

    private function rate(User $user, Item $item, int $rating): Vote
    {
        return Vote::factory()->forItem($item)->byUser($user)->rated($rating)->create();
    }

    public function test_un_perfil_publico_se_ve_sin_sesion(): void
    {
        $user = $this->profileUser();
        $user->profile->update(['birthdate' => '1990-01-01', 'social_links' => ['https://example.test/ana'], 'interests' => [], 'watch_provider_ids' => [8]]);

        $this->getJson('/api/users/ana_99')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.username', 'ana_99')
            ->assertJsonPath('data.name', 'ana_99')
            ->assertJsonPath('data.biography', 'Cinéfila')
            ->assertJsonPath('data.is_public', true)
            ->assertJsonPath('data.is_owner', false)
            ->assertJsonStructure(['data' => ['avatar', 'member_since', 'top_by_category', 'lists', 'reviews']])
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.city')
            ->assertJsonMissingPath('data.birthdate')
            ->assertJsonMissingPath('data.social_links')
            ->assertJsonMissingPath('data.interests')
            ->assertJsonMissingPath('data.watch_provider_ids');
    }

    public function test_un_perfil_privado_da_404_a_terceros(): void
    {
        $this->profileUser(false);

        foreach ([fn () => null, fn () => $this->actingAsUser(), fn () => $this->actingAsAdmin()] as $signIn) {
            $signIn();

            $this->getJson('/api/users/ana_99')
                ->assertNotFound()
                ->assertJsonPath('error.code', 'not_found');
        }
    }

    public function test_un_perfil_privado_es_visible_para_su_dueno(): void
    {
        $owner = $this->profileUser(false);
        $this->actingAs($owner, 'sanctum');

        $this->getJson('/api/users/ana_99')
            ->assertOk()
            ->assertJsonPath('data.is_owner', true)
            ->assertJsonPath('data.is_public', false);
    }

    public function test_un_nombre_inexistente_da_el_mismo_404_que_un_perfil_privado(): void
    {
        $this->profileUser(false);

        $this->assertSame(
            $this->getJson('/api/users/ana_99')->assertNotFound()->json('error'),
            $this->getJson('/api/users/nadie')->assertNotFound()->json('error'),
        );
    }

    public function test_el_nombre_de_usuario_no_distingue_mayusculas(): void
    {
        $this->profileUser();

        $this->getJson('/api/users/Ana_99')
            ->assertOk()
            ->assertJsonPath('data.username', 'ana_99');
    }

    public function test_devuelve_el_top_5_por_categoria(): void
    {
        $user = $this->profileUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $libros = $this->createCategory('libros', 'Libros');
        $juegos = $this->createCategory('juegos', 'Juegos', ['is_active' => false]);

        $ratings = [100, 90, 80, 70, 60, 50];
        foreach ($ratings as $rating) {
            $this->rate($user, $this->createItem($peliculas, ['name' => "Peli {$rating}"]), $rating);
        }
        // Un want, un ítem inactivo y un ítem borrado no cuentan
        Vote::factory()->forItem($this->createItem($peliculas))->byUser($user)->want()->create();
        $this->rate($user, $this->createItem($peliculas, ['status' => Item::STATUS_INACTIVE]), 100);
        $borrado = $this->createItem($peliculas);
        $this->rate($user, $borrado, 100);
        $borrado->delete();

        $this->rate($user, $this->createItem($libros), 80);
        $this->rate($user, $this->createItem($libros), 60);
        $this->rate($user, $this->createItem($juegos), 90);

        $response = $this->getJson('/api/users/ana_99')->assertOk();

        $groups = $response->json('data.top_by_category');
        $this->assertCount(2, $groups);

        $byCategory = collect($groups)->keyBy('category.slug');
        $this->assertSame([100, 90, 80, 70, 60], array_column($byCategory['peliculas']['items'], 'rating'));
        $this->assertCount(5, $byCategory['peliculas']['items']);
        $this->assertCount(2, $byCategory['libros']['items']);
        $this->assertArrayNotHasKey('juegos', $byCategory->all());
    }

    public function test_solo_salen_las_listas_publicas_de_usuario(): void
    {
        $user = $this->profileUser();
        $public = UserList::factory()->public()->create(['user_id' => $user->id]);
        UserList::factory()->create(['user_id' => $user->id, 'visibility' => UserList::VISIBILITY_UNLISTED]);
        UserList::factory()->create(['user_id' => $user->id, 'visibility' => UserList::VISIBILITY_PRIVATE]);
        UserList::factory()->editorial()->create(['user_id' => $user->id]);
        UserList::factory()->public()->create(['user_id' => $user->id])->delete();

        $response = $this->getJson('/api/users/ana_99')->assertOk();

        $this->assertSame([$public->id], $response->json('data.lists.*.id'));
    }

    public function test_salen_las_resenas_recientes_sin_ocultas_ni_respuestas(): void
    {
        $user = $this->profileUser();
        $category = $this->createCategory();
        $reviewed = $this->createItem($category, ['name' => 'Reseñada']);
        $hiddenItem = $this->createItem($category, ['name' => 'Oculta']);
        $plainItem = $this->createItem($category, ['name' => 'Solo comentario']);

        $review = ItemComment::factory()->create([
            'item_id' => $reviewed->id, 'user_id' => $user->id, 'content' => 'Genial',
            'vote_id' => $this->rate($user, $reviewed, 90)->id,
        ]);
        ItemComment::factory()->create([
            'item_id' => $hiddenItem->id, 'user_id' => $user->id, 'is_hidden' => true,
            'vote_id' => $this->rate($user, $hiddenItem, 40)->id,
        ]);
        $plain = ItemComment::factory()->create(['item_id' => $plainItem->id, 'user_id' => $user->id]);
        ItemComment::factory()->create([
            'item_id' => $plainItem->id, 'user_id' => $user->id, 'parent_id' => $plain->id,
            'vote_id' => $this->rate($user, $plainItem, 50)->id,
        ]);

        $response = $this->getJson('/api/users/ana_99')->assertOk();

        $this->assertSame([$review->id], $response->json('data.reviews.*.id'));
        $response->assertJsonPath('data.reviews.0.item.id', $reviewed->id)
            ->assertJsonPath('data.reviews.0.content', 'Genial');
        $this->assertSame(90, $response->json('data.reviews.0.rating'));
        $this->assertSame(90, $response->json('data.reviews.0.rating'));
    }
}

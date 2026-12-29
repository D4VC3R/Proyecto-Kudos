<?php

namespace Tests\Feature\Lists;

use App\Models\User;
use App\Models\UserList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesLists;
use Tests\TestCase;

/**
 * Listas que le gustan al usuario: GET /api/profile/lists/liked. Las de alguien con un bloqueo están en UserBlockTest.
 */
class LikedListsTest extends TestCase
{
    use CountsQueries, CreatesItems, CreatesLists, RefreshDatabase;

    private const URL = '/api/profile/lists/liked';

    private function likedBy(User $user, UserList $list, int $daysAgo = 0): UserList
    {
        $user->likedLists()->attach($list, ['created_at' => now()->subDays($daysAgo)]);

        return $list;
    }

    public function test_sin_sesion_da_401(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_salen_del_me_gusta_mas_reciente_al_mas_antiguo_y_paginadas(): void
    {
        config(['kudos.lists.liked_per_page' => 2]);
        $user = $this->actingAsUser();
        // El orden no sale de cuándo se creó cada lista.
        $middle = $this->likedBy($user, UserList::factory()->public()->create(), 2);
        $newest = $this->likedBy($user, UserList::factory()->public()->create(), 1);
        $oldest = $this->likedBy($user, UserList::factory()->public()->create(), 3);
        $this->likedBy(User::factory()->create(), UserList::factory()->public()->create());

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newest->id, $middle->id])
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson(self::URL.'?page=2')->assertOk()->assertJsonPath('data.*.id', [$oldest->id]);
    }

    public function test_cada_lista_trae_su_autor_sus_portadas_y_sus_totales(): void
    {
        $user = $this->actingAsUser();
        $author = User::factory()->publicProfile()->create(['username' => 'ana']);
        $list = $this->likedBy($user, UserList::factory()->public()->create(['user_id' => $author->id]));
        $this->addEntry($list, $this->createItem($this->createCategory()), 1);
        $this->postJson("/api/lists/{$list->id}/like")->assertOk();

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.author.username', 'ana')
            ->assertJsonPath('data.0.items_count', 1)
            ->assertJsonPath('data.0.likes_count', 1)
            ->assertJsonStructure(['data' => [['items' => [['item' => ['images']]]]]]);
    }

    public function test_solo_salen_las_que_se_pueden_ver(): void
    {
        $user = $this->actingAsUser();
        $unlisted = $this->likedBy($user, UserList::factory()->create(['visibility' => UserList::VISIBILITY_UNLISTED]), 1);
        $this->likedBy($user, UserList::factory()->create());
        $this->likedBy($user, UserList::factory()->public()->create())->delete();
        // Una editorial es del equipo: el bloqueo con quien la creó no la oculta.
        $editorial = $this->likedBy($user, UserList::factory()->editorial()->create(), 2);
        $user->blockedUsers()->attach($editorial->user_id);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$unlisted->id, $editorial->id]);
    }

    public function test_no_hace_una_consulta_por_lista(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();
        $likeAnother = fn () => $this->addEntry(
            $this->likedBy($user, UserList::factory()->public()->create()), $this->createItem($category), 1,
        );
        $request = fn () => $this->getJson(self::URL)->assertOk();

        $likeAnother();
        // La primera petición carga también los roles del usuario, que en las siguientes ya están.
        $request();
        $one = $this->countColdQueries($request);
        $likeAnother();
        $likeAnother();

        $this->assertSame($one, $this->countColdQueries($request));
    }
}

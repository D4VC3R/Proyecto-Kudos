<?php

namespace Tests\Feature\Social;

use App\Models\ItemComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * `username` en los comentarios, el ranking de usuarios y la ficha: solo sale si el perfil se puede abrir.
 */
class PublicUsernameTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /**
     * @return array<string, array{?string, bool, ?string}>
     */
    public static function profiles(): array
    {
        return [
            'perfil público' => ['ana_99', true, 'ana_99'],
            'perfil privado' => ['ana_99', false, null],
            'sin nombre de usuario' => [null, true, null],
        ];
    }

    private function userWithProfile(?string $username, bool $isPublic): User
    {
        $user = User::factory()->create(['total_kudos' => 100]);
        $user->forceFill(['username' => $username])->save();
        $user->profile->update(['is_public' => $isPublic]);

        return $user->fresh();
    }

    #[DataProvider('profiles')]
    public function test_el_autor_de_un_comentario_y_el_de_una_respuesta(?string $username, bool $isPublic, ?string $expected): void
    {
        $author = $this->userWithProfile($username, $isPublic);
        $item = $this->createItem($this->createCategory());
        // El hilo mezcla al autor con otra cuenta sin perfil público: cada nivel lleva el suyo.
        $other = User::factory()->create();
        $thread = ItemComment::factory()->create(['item_id' => $item->id, 'user_id' => $author->id, 'created_at' => now()]);
        ItemComment::factory()->create(['item_id' => $item->id, 'user_id' => $other->id, 'parent_id' => $thread->id]);
        $otherThread = ItemComment::factory()->create(['item_id' => $item->id, 'user_id' => $other->id, 'created_at' => now()->subHour()]);
        ItemComment::factory()->create(['item_id' => $item->id, 'user_id' => $author->id, 'parent_id' => $otherThread->id]);

        $response = $this->getJson("/api/items/{$item->id}/comments")->assertOk();

        $this->assertSame($expected, $response->json('data.0.user.username'));
        $this->assertNull($response->json('data.0.replies.0.user.username'));
        $this->assertNull($response->json('data.1.user.username'));
        $this->assertSame($expected, $response->json('data.1.replies.0.user.username'));
        $response->assertJsonStructure(['data' => [['user' => ['username'], 'replies' => [['user' => ['username']]]]]]);
    }

    #[DataProvider('profiles')]
    public function test_un_comentario_recien_creado_y_editado(?string $username, bool $isPublic, ?string $expected): void
    {
        $item = $this->createItem($this->createCategory());
        Sanctum::actingAs($this->userWithProfile($username, $isPublic));

        $created = $this->postJson("/api/items/{$item->id}/comments", ['content' => 'Muy recomendable'])
            ->assertCreated()
            ->assertJsonPath('data.user.username', $expected);

        $this->putJson('/api/comments/'.$created->json('data.id'), ['content' => 'Imprescindible'])
            ->assertOk()
            ->assertJsonPath('data.user.username', $expected);
    }

    #[DataProvider('profiles')]
    public function test_las_filas_del_ranking_de_usuarios(?string $username, bool $isPublic, ?string $expected): void
    {
        $user = $this->userWithProfile($username, $isPublic);
        User::factory()->create(['total_kudos' => 10]);
        Sanctum::actingAs($user);

        $this->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('data.top_page.0.id', $user->id)
            ->assertJsonPath('data.top_page.0.username', $expected)
            ->assertJsonPath('data.top_page.1.username', null)
            ->assertJsonPath('data.my_page_data.0.username', $expected)
            ->assertJsonStructure(['data' => ['top_page' => [['username']], 'my_page_data' => [['username']]]]);
    }

    #[DataProvider('profiles')]
    public function test_el_creador_de_la_ficha(?string $username, bool $isPublic, ?string $expected): void
    {
        $creator = $this->userWithProfile($username, $isPublic);
        $item = $this->createItem($this->createCategory(), ['creator_id' => $creator->id]);

        $this->getJson("/api/items/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.creator.name', $creator->username)
            ->assertJsonPath('data.creator.username', $expected)
            ->assertJsonStructure(['data' => ['creator' => ['username']]]);
    }
}

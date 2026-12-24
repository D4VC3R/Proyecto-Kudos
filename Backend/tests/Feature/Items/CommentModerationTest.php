<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\ItemComment;
use App\Models\Report;
use App\Models\User;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Edición, borrado y moderación de comentarios, con el aviso al autor (exposición de motivos de la DSA) y el registro de la decisión.
 */
class CommentModerationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kudos.legal.contact_email' => 'legal@kudos.test']);
        $this->item = $this->createItem($this->createCategory());
    }

    private function commentBy(?User $author, array $attrs = []): ItemComment
    {
        return ItemComment::factory()->create(array_merge([
            'item_id' => $this->item->id,
            'user_id' => $author?->id,
            'content' => 'Comentario original',
        ], $attrs));
    }

    public function test_el_autor_edita_su_comentario(): void
    {
        $author = $this->actingAsUser();
        $comment = $this->commentBy($author);

        $this->putJson("/api/comments/{$comment->id}", ['content' => 'Texto editado'])
            ->assertOk()
            ->assertJsonPath('data.content', 'Texto editado');

        $this->assertDatabaseHas('item_comments', ['id' => $comment->id, 'content' => 'Texto editado']);
    }

    public function test_editar_un_comentario_ajeno_da_403(): void
    {
        $comment = $this->commentBy(User::factory()->create());
        $this->actingAsUser();

        $this->putJson("/api/comments/{$comment->id}", ['content' => 'Texto editado'])
            ->assertForbidden();

        $this->assertDatabaseHas('item_comments', ['id' => $comment->id, 'content' => 'Comentario original']);
    }

    public function test_el_autor_no_puede_editar_su_comentario_oculto(): void
    {
        $author = $this->actingAsUser();
        $comment = $this->commentBy($author, ['is_hidden' => true]);

        $this->putJson("/api/comments/{$comment->id}", ['content' => 'Texto editado'])
            ->assertForbidden();

        $this->assertDatabaseHas('item_comments', ['id' => $comment->id, 'content' => 'Comentario original']);
    }

    public function test_un_admin_puede_editar_cualquier_comentario(): void
    {
        $comment = $this->commentBy(User::factory()->create());
        $this->actingAsAdmin();

        $this->putJson("/api/comments/{$comment->id}", ['content' => 'Texto editado por moderación'])
            ->assertOk();

        $this->assertDatabaseHas('item_comments', ['id' => $comment->id, 'content' => 'Texto editado por moderación']);
    }

    public function test_editar_un_comentario_con_contenido_vacio_da_422(): void
    {
        $author = $this->actingAsUser();
        $comment = $this->commentBy($author);

        $this->putJson("/api/comments/{$comment->id}", ['content' => ''])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['content']]]);

        $this->assertDatabaseHas('item_comments', ['id' => $comment->id, 'content' => 'Comentario original']);
    }

    public function test_el_autor_no_puede_borrar_su_comentario(): void
    {
        $author = $this->actingAsUser();
        $comment = $this->commentBy($author);

        $this->deleteJson("/api/comments/{$comment->id}")->assertForbidden();

        $this->assertNotSoftDeleted($comment);
    }

    public function test_un_admin_oculta_y_restaura_un_comentario(): void
    {
        $comment = $this->commentBy(User::factory()->create());
        $admin = $this->actingAsAdmin();

        $this->patchJson("/api/admin/comments/{$comment->id}/hide", ['reason' => 'Spam'])
            ->assertOk()
            ->assertJsonPath('data.is_hidden', true);

        $hidden = $comment->fresh();
        $this->assertTrue($hidden->is_hidden);
        $this->assertSame($admin->id, $hidden->hidden_by);
        $this->assertSame('Spam', $hidden->hidden_reason);

        $this->patchJson("/api/admin/comments/{$comment->id}/unhide")
            ->assertOk()
            ->assertJsonPath('data.is_hidden', false);

        $restored = $comment->fresh();
        $this->assertFalse($restored->is_hidden);
        $this->assertNull($restored->hidden_by);
        $this->assertNull($restored->hidden_reason);
    }

    public function test_un_usuario_normal_recibe_403_al_ocultar_o_restaurar(): void
    {
        $author = User::factory()->create();
        $visible = $this->commentBy($author);
        $hidden = $this->commentBy($author, ['is_hidden' => true]);
        $this->seedRoles();
        $this->actingAsUser();

        $this->patchJson("/api/admin/comments/{$visible->id}/hide", ['reason' => 'Spam'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');

        $this->patchJson("/api/admin/comments/{$hidden->id}/unhide")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertFalse($visible->fresh()->is_hidden);
        $this->assertTrue($hidden->fresh()->is_hidden);
    }

    public function test_un_usuario_baneado_no_puede_editar_su_comentario(): void
    {
        $author = $this->actingAsUser(['is_banned' => true, 'banned_until' => null]);
        $comment = $this->commentBy($author);

        $this->putJson("/api/comments/{$comment->id}", ['content' => 'Texto editado'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertDatabaseHas('item_comments', ['id' => $comment->id, 'content' => 'Comentario original']);
    }

    public function test_un_invitado_recibe_401_en_las_rutas_de_comentarios(): void
    {
        $comment = $this->commentBy(User::factory()->create());

        $routes = [
            ['PUT', "/api/comments/{$comment->id}", ['content' => 'Texto editado']],
            ['DELETE', "/api/comments/{$comment->id}", []],
            ['PATCH', "/api/admin/comments/{$comment->id}/hide", ['reason' => 'Spam']],
            ['PATCH', "/api/admin/comments/{$comment->id}/unhide", []],
        ];

        foreach ($routes as [$method, $uri, $payload]) {
            $this->json($method, $uri, $payload)
                ->assertUnauthorized()
                ->assertJsonPath('error.code', 'unauthenticated');
        }
    }

    public function test_ocultar_desde_el_panel_avisa_al_autor_con_el_motivo(): void
    {
        $author = User::factory()->create();
        $comment = $this->commentBy($author);
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/comments/{$comment->id}/hide", ['reason' => 'Spam'])->assertOk();

        $this->assertCount(1, $author->notifications);
        $data = $author->notifications->first()->data;
        $this->assertSame('content_removed', $data['kind']);
        $this->assertSame('hidden', $data['action']);
        $this->assertSame('comment', $data['content_type']);
        $this->assertSame('Spam', $data['reason']);
        $this->assertSame('legal@kudos.test', $data['appeal_contact']);
    }

    public function test_ocultar_sin_motivo_avisa_con_el_motivo_generico(): void
    {
        $author = User::factory()->create();
        $comment = $this->commentBy($author);
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/comments/{$comment->id}/hide")->assertOk();

        $this->assertCount(1, $author->notifications);
        $data = $author->notifications->first()->data;
        $this->assertSame(Report::REASON_LABELS['otro'], $data['reason']);
        $this->assertStringNotContainsString('Motivo: .', $data['message']);
    }

    public function test_borrar_como_admin_avisa_al_autor(): void
    {
        $author = User::factory()->create();
        $comment = $this->commentBy($author);
        $this->actingAsAdmin();

        $this->deleteJson("/api/comments/{$comment->id}")->assertOk();

        $this->assertSoftDeleted($comment);
        $this->assertCount(1, $author->notifications);
        $data = $author->notifications->first()->data;
        $this->assertSame('deleted', $data['action']);
        $this->assertSame('comment', $data['content_type']);
    }

    public function test_restaurar_no_avisa_al_autor(): void
    {
        $author = User::factory()->create();
        $comment = $this->commentBy($author, ['is_hidden' => true]);
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/comments/{$comment->id}/unhide")->assertOk();

        $this->assertCount(0, $author->notifications);
    }

    public function test_el_admin_que_modera_su_propio_comentario_no_recibe_aviso(): void
    {
        $admin = $this->actingAsAdmin();
        $comment = $this->commentBy($admin);

        $this->patchJson("/api/admin/comments/{$comment->id}/hide", ['reason' => 'Spam'])->assertOk();

        $this->assertCount(0, $admin->notifications);
    }

    public function test_un_comentario_anonimizado_se_oculta_sin_aviso(): void
    {
        $comment = $this->commentBy(null);
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/comments/{$comment->id}/hide", ['reason' => 'Spam'])->assertOk();

        $this->assertTrue($comment->fresh()->is_hidden);
        $this->assertSame(0, DB::table('notifications')->count());
    }

    #[TestWith(['hide', 'PATCH', '/api/admin/comments/%s/hide', 'Spam'])]
    #[TestWith(['unhide', 'PATCH', '/api/admin/comments/%s/unhide', null])]
    #[TestWith(['delete', 'DELETE', '/api/comments/%s', null])]
    public function test_cada_accion_del_admin_queda_en_el_registro_de_moderacion(string $action, string $method, string $uri, ?string $reason): void
    {
        $comment = $this->commentBy(User::factory()->create(), ['is_hidden' => $action === 'unhide']);
        $this->actingAsAdmin();

        $this->mock(ModerationAuditLogger::class, function (MockInterface $mock) use ($comment, $action, $reason) {
            $mock->shouldReceive('logCommentModeration')
                ->once()
                ->withArgs(fn ($c, $admin, $a, $r) => $c->id === $comment->id && $a === $action && $r === $reason);
        });

        $this->json($method, sprintf($uri, $comment->id), array_filter(['reason' => $reason]))->assertOk();
    }

    public function test_el_logger_de_comentarios_escribe_en_el_canal_moderation(): void
    {
        $admin = User::factory()->create();
        $comment = $this->commentBy(User::factory()->create());

        Log::shouldReceive('channel')->once()->with('moderation')->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(
            fn ($message, $context) => $message === 'admin.comment.moderation'
                && $context['action'] === 'hide'
                && $context['comment_id'] === $comment->id
        );

        app(ModerationAuditLogger::class)->logCommentModeration($comment, $admin, 'hide', 'Spam');
    }
}

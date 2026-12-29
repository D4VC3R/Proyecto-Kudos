<?php

namespace Tests\Feature\Admin;

use App\Jobs\Catalog\SyncPlacePhotosJob;
use App\Models\Item;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Edición, moderación y borrado de ítems desde el panel.
 */
class AdminItemModerationTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_un_admin_edita_un_item_desde_el_panel(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory());

        $this->putJson("/api/admin/items/{$item->id}", [
            'name' => 'Nombre corregido',
            'description' => 'Descripción corregida desde el panel de moderación.',
            'moderation_reason' => 'Errata',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nombre corregido');

        $this->assertDatabaseHas('items', ['id' => $item->id, 'name' => 'Nombre corregido']);
    }

    public function test_un_admin_cambia_la_categoria_y_el_estado_desde_el_panel(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory());
        $series = $this->createCategory('series', 'Series');

        $this->putJson("/api/admin/items/{$item->id}", [
            'category_id' => $series->id,
            'status' => 'inactive',
            'moderation_reason' => 'Mal clasificada',
        ])->assertOk();

        $this->assertDatabaseHas('items', ['id' => $item->id, 'category_id' => $series->id, 'status' => 'inactive']);
    }

    public function test_editar_desde_el_panel_con_datos_invalidos_da_422(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory());

        $this->putJson("/api/admin/items/{$item->id}", ['description' => 'corta'])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['description']]]);

        $this->putJson("/api/admin/items/{$item->id}", ['status' => 'borrado'])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['status']]]);

        $fresh = $item->fresh();
        $this->assertSame($item->name, $fresh->name);
        $this->assertSame($item->description, $fresh->description);
        $this->assertSame('active', $fresh->status);
    }

    public function test_moderate_desactiva_un_item_con_motivo(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory());

        $this->patchJson("/api/admin/items/{$item->id}/moderate", ['status' => 'inactive', 'reason' => 'Ficha duplicada'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'inactive']);
    }

    public function test_moderate_sin_motivo_al_desactivar_da_422(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory());

        $this->patchJson("/api/admin/items/{$item->id}/moderate", ['status' => 'inactive'])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'active']);
    }

    public function test_moderate_reactiva_un_item_sin_motivo(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);

        $this->patchJson("/api/admin/items/{$item->id}/moderate", ['status' => 'active'])
            ->assertOk();

        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'active']);
    }

    public function test_editar_desde_el_panel_con_images_no_cambia_las_imagenes(): void
    {
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory());
        $original = $item->images;

        $this->putJson("/api/admin/items/{$item->id}", [
            'name' => 'Nombre corregido',
            'images' => [['path' => 'otra/ruta.jpg', 'disk' => 'public']],
            'moderation_reason' => 'Errata',
        ])->assertOk();

        $this->assertEquals($original, $item->fresh()->images);
        $this->assertSame('Nombre corregido', $item->fresh()->name);
    }

    public function test_borrar_un_item_queda_en_el_registro_de_moderacion(): void
    {
        $actor = $this->actingAsAdmin();
        $target = $this->createItem($this->createCategory());

        $this->mock(ModerationAuditLogger::class, function (MockInterface $mock) use ($target, $actor) {
            $mock->shouldReceive('logItemModeration')
                ->once()
                ->withArgs(fn ($item, $admin, $action) => $item->id === $target->id && $admin->id === $actor->id && $action === 'admin_delete_item');
        });

        $this->deleteJson("/api/items/{$target->id}")->assertOk();

        $this->assertSoftDeleted($target);
    }

    public function test_un_admin_descarta_una_foto_de_un_destino_y_se_busca_otra(): void
    {
        Queue::fake();
        $this->actingAsAdmin();
        $item = $this->createItem($this->createCategory('destinos', 'Destinos'), ['gallery' => [$this->commonsPhoto('A.jpg'), $this->commonsPhoto('B.jpg')]]);
        $url = $item->gallery[0]['source_url'];

        $this->deleteJson("/api/admin/items/{$item->id}/photos", ['source_url' => $url])
            ->assertOk()
            ->assertJsonCount(1, 'data.gallery')
            ->assertJsonPath('data.gallery.0.source_url', $item->gallery[1]['source_url']);

        $this->assertSame([$url], $item->fresh()->discarded_photos);
        Queue::assertPushed(SyncPlacePhotosJob::class, fn (SyncPlacePhotosJob $job) => $job->itemId === $item->id);

        $this->deleteJson("/api/admin/items/{$item->id}/photos", ['source_url' => $url])
            ->assertStatus(422)
            ->assertJsonPath('error.details.source_url.0', 'Esa foto ya no está en la ficha.');
    }

    public function test_solo_un_admin_descarta_fotos(): void
    {
        Queue::fake();
        $this->actingAsUser();
        $item = $this->createItem($this->createCategory(), ['gallery' => [$this->commonsPhoto('A.jpg')]]);

        $this->deleteJson("/api/admin/items/{$item->id}/photos", ['source_url' => $item->gallery[0]['source_url']])->assertForbidden();

        $this->assertCount(1, $item->fresh()->gallery);
        Queue::assertNothingPushed();
    }

    /** @return array<string, string> */
    private function commonsPhoto(string $file): array
    {
        return [
            'thumb' => "https://upload.wikimedia.org/500px-{$file}",
            'large' => "https://upload.wikimedia.org/1280px-{$file}",
            'license' => 'CC BY 4.0',
            'author' => 'Ana Autora',
            'source_url' => "https://commons.wikimedia.org/wiki/File:{$file}",
        ];
    }
}

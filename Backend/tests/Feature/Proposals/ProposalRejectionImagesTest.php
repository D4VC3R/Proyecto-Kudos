<?php

namespace Tests\Feature\Proposals;

use App\Contracts\Media\MediaStorageInterface;
use App\Models\Category;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Al rechazar una propuesta se borran sus imágenes (todas las variantes) después del commit; pedir cambios no las toca.
 */
class ProposalRejectionImagesTest extends TestCase
{
    use CreatesItems, InteractsWithUsers, RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->category = $this->createCategory('peliculas');
    }

    /**
     * @return array{0: Proposal, 1: list<string>}
     */
    private function proposalWithStoredImages(): array
    {
        $proposal = Proposal::factory()->create([
            'creator_id' => User::factory()->create()->id,
            'category_id' => $this->category->id,
        ]);
        $dir = "proposals/peliculas/{$proposal->id}";
        $paths = ["$dir/a-thumb.webp", "$dir/a-banner.webp", "$dir/b-thumb.webp", "$dir/b-banner.webp"];
        foreach ($paths as $path) {
            Storage::disk('public')->put($path, 'x');
        }
        $proposal->update(['images' => [
            ['variants' => ['thumb' => $paths[0], 'banner' => $paths[1]], 'meta' => [], 'disk' => 'public', 'alt' => null, 'order' => 0],
            ['variants' => ['thumb' => $paths[2], 'banner' => $paths[3]], 'meta' => [], 'disk' => 'public', 'alt' => null, 'order' => 1],
        ]]);

        return [$proposal, $paths];
    }

    public function test_rechazar_una_propuesta_borra_sus_imagenes(): void
    {
        [$proposal, $paths] = $this->proposalWithStoredImages();
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/proposals/{$proposal->id}/review", [
            'status' => 'rejected',
            'admin_notes' => 'No encaja en el catálogo.',
        ])->assertOk()->assertJsonPath('data.images', []);

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
        $this->assertSame([], $proposal->fresh()->images);
        $this->assertSame(Proposal::STATUS_REJECTED, $proposal->fresh()->status);
    }

    public function test_las_imagenes_se_borran_despues_del_commit(): void
    {
        [$proposal] = $this->proposalWithStoredImages();
        $this->actingAsAdmin();

        $levels = [];
        $this->mock(MediaStorageInterface::class, function (MockInterface $mock) use (&$levels) {
            $mock->shouldReceive('delete')
                ->times(4)
                ->andReturnUsing(function () use (&$levels) {
                    $levels[] = DB::transactionLevel();
                });
        });
        $base = DB::transactionLevel();

        $this->patchJson("/api/admin/proposals/{$proposal->id}/review", [
            'status' => 'rejected',
            'admin_notes' => 'No encaja en el catálogo.',
        ])->assertOk();

        $this->assertSame([$base, $base, $base, $base], $levels);
    }

    public function test_pedir_cambios_no_borra_las_imagenes(): void
    {
        [$proposal, $paths] = $this->proposalWithStoredImages();
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/proposals/{$proposal->id}/review", [
            'status' => 'changes_requested',
            'admin_notes' => 'Añade una descripción más larga.',
        ])->assertOk();

        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
        }
        $this->assertCount(2, $proposal->fresh()->images);
    }

    public function test_no_borra_rutas_fuera_de_la_carpeta_de_propuestas(): void
    {
        $proposal = Proposal::factory()->create([
            'creator_id' => User::factory()->create()->id,
            'category_id' => $this->category->id,
        ]);
        Storage::disk('public')->put('items/peliculas/1/poster.webp', 'x');
        $proposal->update(['images' => [[
            'variants' => ['thumb' => 'items/peliculas/1/poster.webp'],
            'meta' => [],
            'disk' => 'public',
            'alt' => null,
            'order' => 0,
        ]]]);
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/proposals/{$proposal->id}/review", [
            'status' => 'rejected',
            'admin_notes' => 'No encaja en el catálogo.',
        ])->assertOk();

        Storage::disk('public')->assertExists('items/peliculas/1/poster.webp');
    }
}

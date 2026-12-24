<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Proposal;
use App\Services\Media\MediaManager;
use App\Services\Media\RemoteImageException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

/**
 * La imagen al crear una propuesta y al editarla: si falla, la propuesta se guarda igualmente y la respuesta lo indica.
 * Los demasiados píxeles están en ImagePixelLimitTest.
 */
class ProposalImagesTest extends TestCase
{
    use CreatesItems, FakesRemoteImages, RefreshDatabase;

    private const IMAGE_URL = 'https://image.tmdb.org/t/p/w780/a.jpg';

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->fakeHostResolver();
        $this->category = $this->createCategory();
    }

    private function validPayload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Película propuesta',
            'description' => 'Una descripción de al menos veinte caracteres.',
            'category_id' => $this->category->id,
        ], $extra);
    }

    public function test_store_con_el_procesado_de_imagenes_fallando_responde_201_con_images_failed(): void
    {
        Exceptions::fake();
        // La imagen se descarga bien; el job falla al resolver sus dependencias.
        Http::fake(['image.tmdb.org/*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);
        $this->app->bind(MediaManager::class, function () {
            throw new \RuntimeException('Fallo simulado al procesar las imágenes.');
        });
        $this->actingAsUser();

        $this->postJson('/api/proposals', $this->validPayload(['image_path' => self::IMAGE_URL]))
            ->assertCreated()
            ->assertJsonPath('meta.images_failed', true);

        $proposal = Proposal::where('name', 'Película propuesta')->firstOrFail();
        $this->assertSame([], $proposal->images);
        Exceptions::assertReported(\RuntimeException::class);
    }

    public function test_store_con_la_descarga_de_la_url_fallando_responde_201_con_images_failed(): void
    {
        Exceptions::fake();
        Http::fake(['image.tmdb.org/*' => Http::response('', 404)]);
        $this->actingAsUser();

        $this->postJson('/api/proposals', $this->validPayload(['image_path' => self::IMAGE_URL]))
            ->assertCreated()
            ->assertJsonPath('meta.images_failed', true);

        $this->assertSame([], Proposal::where('name', 'Película propuesta')->firstOrFail()->images);
        Exceptions::assertReported(RemoteImageException::class);
    }

    public function test_store_sin_imagenes_no_anade_images_failed(): void
    {
        $this->actingAsUser();

        $this->postJson('/api/proposals', $this->validPayload())
            ->assertCreated()
            ->assertJsonMissingPath('meta.images_failed');
    }

    /** Propuesta del usuario de la sesión con cambios solicitados y su imagen en el disco. */
    private function proposalWithImage(): Proposal
    {
        $proposal = Proposal::factory()->changesRequested()->create([
            'creator_id' => $this->actingAsUser()->id,
            'category_id' => $this->category->id,
        ]);
        $variants = [
            'thumb' => "proposals/peliculas/{$proposal->id}/a-thumb.webp",
            'banner' => "proposals/peliculas/{$proposal->id}/a-banner.webp",
        ];
        foreach ($variants as $path) {
            Storage::disk('public')->put($path, 'x');
        }
        $proposal->update(['images' => [['variants' => $variants, 'meta' => [], 'disk' => 'public', 'alt' => null, 'order' => 0]]]);

        return $proposal;
    }

    private function assertKeepsImage(Proposal $proposal): void
    {
        $this->assertEquals($proposal->images, $proposal->fresh()->images);
        Storage::disk('public')->assertExists($proposal->ownImagePaths());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith([[]], 'sin el campo')]
    #[TestWith([['image_path' => '']], 'con el campo vacío')]
    public function test_editar_sin_imagen_conserva_la_guardada(array $image): void
    {
        $proposal = $this->proposalWithImage();

        $this->putJson("/api/proposals/{$proposal->id}", $this->validPayload($image))
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('meta.images_failed');

        $this->assertSame('Película propuesta', $proposal->fresh()->name);
        $this->assertKeepsImage($proposal);
    }

    #[TestWith([true], 'subida')]
    #[TestWith([false], 'por URL')]
    public function test_editar_con_una_imagen_nueva_sustituye_la_guardada_y_borra_sus_archivos(bool $uploaded): void
    {
        Http::fake(['image.tmdb.org/*' => Http::response($this->fakePng(300, 200), 200, ['Content-Type' => 'image/png'])]);
        $proposal = $this->proposalWithImage();
        $image = $uploaded ? UploadedFile::fake()->image('a.png', 300, 200) : self::IMAGE_URL;

        $this->putJson("/api/proposals/{$proposal->id}", $this->validPayload(['image_path' => $image]))
            ->assertOk()
            ->assertJsonMissingPath('meta.images_failed');

        $edited = $proposal->fresh();
        $this->assertCount(1, $edited->images);
        $this->assertSame(300, $edited->images[0]['meta']['width']);
        // Solo quedan en el disco los archivos de la imagen nueva.
        $this->assertEqualsCanonicalizing($edited->ownImagePaths(), Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith([404, ''], 'la descarga')]
    #[TestWith([200, null], 'el procesado')]
    public function test_editar_con_una_imagen_que_falla_guarda_el_resto_y_conserva_la_anterior(int $status, ?string $body): void
    {
        Exceptions::fake();
        Http::fake(['image.tmdb.org/*' => Http::response($body ?? $this->fakePng(), $status, ['Content-Type' => 'image/png'])]);
        $proposal = $this->proposalWithImage();
        // Solo llega a usarse si la descarga va bien.
        $this->mock(MediaManager::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('processItemVariants')->andThrow(new \RuntimeException('Imagen corrupta')));

        $this->putJson("/api/proposals/{$proposal->id}", $this->validPayload(['image_path' => self::IMAGE_URL]))
            ->assertOk()
            ->assertJsonPath('meta.images_failed', true);

        $this->assertSame('Película propuesta', $proposal->fresh()->name);
        $this->assertKeepsImage($proposal);
        Exceptions::assertReportedCount(1);
    }

    public function test_editar_la_devuelve_a_pendiente_si_piden_cambios_mientras_se_descarga_la_imagen(): void
    {
        $proposal = $this->proposalWithImage();
        $proposal->update(['status' => Proposal::STATUS_PENDING]);
        $series = $this->createCategory('series', 'Series');
        Http::fake(['image.tmdb.org/*' => function () use ($proposal) {
            Proposal::whereKey($proposal->id)->update(['status' => Proposal::STATUS_CHANGES_REQUESTED]);

            return Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']);
        }]);

        $this->putJson("/api/proposals/{$proposal->id}", $this->validPayload(['image_path' => self::IMAGE_URL, 'category_id' => $series->id]))
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.category_id', $series->id);

        // La imagen va a la carpeta de la categoría nueva.
        $this->assertStringStartsWith("proposals/series/{$proposal->id}/", $proposal->fresh()->ownImagePaths()[0]);
    }

    public function test_editar_da_409_si_la_aceptan_mientras_se_descarga_la_imagen(): void
    {
        $proposal = $this->proposalWithImage();
        Http::fake(['image.tmdb.org/*' => function () use ($proposal) {
            Proposal::whereKey($proposal->id)->update(['status' => Proposal::STATUS_ACCEPTED]);

            return Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png']);
        }]);

        $this->putJson("/api/proposals/{$proposal->id}", $this->validPayload(['image_path' => self::IMAGE_URL]))
            ->assertConflict();

        $this->assertSame(Proposal::STATUS_ACCEPTED, $proposal->fresh()->status);
        $this->assertKeepsImage($proposal);
    }
}

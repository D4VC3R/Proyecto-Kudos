<?php

namespace Tests\Feature\Items;

use App\Models\Category;
use App\Models\Proposal;
use App\Services\Media\MediaManager;
use App\Services\Media\RemoteImageException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

/**
 * Crear una propuesta no falla si el procesado de imágenes falla, pero la respuesta lo indica.
 */
class ProposalStoreImagesTest extends TestCase
{
    use CreatesItems, FakesRemoteImages, RefreshDatabase;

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

        $this->postJson('/api/proposals', $this->validPayload(['image_path' => 'https://image.tmdb.org/t/p/w780/a.jpg']))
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

        $this->postJson('/api/proposals', $this->validPayload(['image_path' => 'https://image.tmdb.org/t/p/w780/a.jpg']))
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
}

<?php

namespace Tests\Unit\Services\Media;

use App\Services\Media\ImageTooLargeException;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

/**
 * El flujo HTTP guarda en `temp_uploads` desde un único sitio las subidas y las imágenes de las URL, que se descargan
 * antes de escribir nada en la base de datos.
 */
class TemporaryUploadStoreTest extends TestCase
{
    use FakesRemoteImages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_un_archivo_subido_se_guarda_en_temp_uploads(): void
    {
        $path = app(TemporaryUploadStore::class)->resolve(UploadedFile::fake()->image('a.png'));

        $this->assertIsString($path);
        $this->assertStringStartsWith('temp_uploads/', $path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_una_url_se_descarga_a_temp_uploads(): void
    {
        $this->fakeHostResolver();
        Http::preventStrayRequests();
        Http::fake(['example.com/*' => Http::response($this->fakePng(), 200, ['Content-Type' => 'image/png'])]);

        $path = app(TemporaryUploadStore::class)->resolve('https://example.com/a.png');

        $this->assertIsString($path);
        $this->assertStringStartsWith('temp_uploads/', $path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_una_url_con_demasiados_pixeles_no_deja_temporal(): void
    {
        $this->fakeHostResolver();
        Http::preventStrayRequests();
        Http::fake(['example.com/*' => Http::response($this->fakeFlatPng(8000, 8000), 200, ['Content-Type' => 'image/png'])]);

        $this->assertThrows(
            fn () => app(TemporaryUploadStore::class)->resolve('https://example.com/a.png'),
            ImageTooLargeException::class,
        );
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_discard_borra_el_temporal_y_acepta_null(): void
    {
        $store = app(TemporaryUploadStore::class);
        $path = $store->resolve(UploadedFile::fake()->image('a.png'));

        $store->discard($path);
        $store->discard(null);

        Storage::disk('local')->assertMissing($path);
    }

    public function test_null_o_cadena_vacia_devuelven_null(): void
    {
        $store = app(TemporaryUploadStore::class);

        $this->assertNull($store->resolve(null));
        $this->assertNull($store->resolve(''));
    }
}

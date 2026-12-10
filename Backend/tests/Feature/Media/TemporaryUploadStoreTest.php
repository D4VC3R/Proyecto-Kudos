<?php

namespace Tests\Feature\Media;

use App\Services\Media\TemporaryUploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * El flujo HTTP guarda las subidas en `temp_uploads` desde un único sitio y deja pasar las URL tal cual.
 */
class TemporaryUploadStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_un_archivo_subido_se_guarda_en_temp_uploads(): void
    {
        $path = (new TemporaryUploadStore)->resolve(UploadedFile::fake()->image('a.png'));

        $this->assertIsString($path);
        $this->assertStringStartsWith('temp_uploads/', $path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_una_url_se_devuelve_tal_cual(): void
    {
        $this->assertSame(
            'https://example.com/a.png',
            (new TemporaryUploadStore)->resolve('https://example.com/a.png')
        );
    }

    public function test_null_o_cadena_vacia_devuelven_null(): void
    {
        $store = new TemporaryUploadStore;

        $this->assertNull($store->resolve(null));
        $this->assertNull($store->resolve(''));
    }
}

<?php

namespace Tests\Feature\Media;

use App\Models\Category;
use App\Models\Proposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

/**
 * Avatares e imágenes de propuestas: una imagen con más píxeles que `media.max_pixels` se rechaza con un 422 antes
 * de decodificarla, venga subida o por URL; las normales se siguen procesando. PUT /profile, POST /proposals
 * y PUT /proposals/{id} comparten el límite `image-uploads`.
 */
class ImagePixelLimitTest extends TestCase
{
    use CreatesItems, FakesRemoteImages, RefreshDatabase;

    private const IMAGE_URL = 'https://image.tmdb.org/t/p/w780/a.png';

    private const MESSAGE = 'La imagen tiene demasiados píxeles: el máximo es de 25 megapíxeles.';

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->category = $this->createCategory();
        $this->fakeHostResolver();
    }

    /** PNG plano de 64 MP y unos 10 KB: pasa el límite de peso y GD necesitaría más de 512 MB para abrirlo. */
    private function hugeFlatPng(): string
    {
        return $this->fakeFlatPng(8000, 8000);
    }

    /** Lo que se envía en el campo de imagen: el archivo o una URL que lo devuelve. */
    private function hugeImage(bool $uploaded): UploadedFile|string
    {
        $this->fakeRemoteImage($this->hugeFlatPng());

        return $uploaded ? UploadedFile::fake()->createWithContent('grande.png', $this->hugeFlatPng()) : self::IMAGE_URL;
    }

    private function fakeRemoteImage(string $content): void
    {
        Http::fake([self::IMAGE_URL => Http::response($content, 200, ['Content-Type' => 'image/png'])]);
    }

    private function proposalPayload(mixed $image): array
    {
        return [
            'name' => 'Película propuesta',
            'description' => 'Una descripción de al menos veinte caracteres.',
            'category_id' => $this->category->id,
            'image_path' => $image,
        ];
    }

    public function test_el_png_plano_grande_pesa_menos_que_el_limite_de_peso(): void
    {
        $this->assertLessThan(config('media.max_upload_size'), strlen($this->hugeFlatPng()));
        $this->assertSame([8000, 8000], array_slice(getimagesizefromstring($this->hugeFlatPng()), 0, 2));
    }

    #[TestWith([true], 'subido')]
    #[TestWith([false], 'por URL')]
    public function test_un_avatar_con_demasiados_pixeles_se_rechaza_sin_tocar_el_perfil(bool $uploaded): void
    {
        $user = $this->actingAsUser();

        $this->putJson('/api/profile', ['biography' => 'Nueva biografía', 'avatar' => $this->hugeImage($uploaded)])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details.avatar.0', self::MESSAGE);

        $this->assertNull($user->profile->fresh()->avatar);
        $this->assertNotSame('Nueva biografía', $user->profile->fresh()->biography);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_un_avatar_normal_se_sigue_procesando_subido_o_por_url(): void
    {
        $user = $this->actingAsUser();

        $this->putJson('/api/profile', ['avatar' => UploadedFile::fake()->image('a.png', 300, 200)])->assertOk();
        $uploaded = $user->profile->fresh()->avatar;
        $this->assertNotNull($uploaded);
        Storage::disk('public')->assertExists($uploaded);

        $this->fakeRemoteImage($this->fakePng(300, 200));
        $this->putJson('/api/profile', ['avatar' => self::IMAGE_URL])->assertOk();
        $downloaded = $user->profile->fresh()->avatar;
        $this->assertNotSame($uploaded, $downloaded);
        Storage::disk('public')->assertExists($downloaded);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_el_temporal_del_avatar_se_borra_si_falla_la_escritura_del_perfil(): void
    {
        $this->actingAsUser(['username' => 'ocupado']);
        $this->actingAsUser();
        $this->fakeRemoteImage($this->fakePng());

        $this->putJson('/api/profile', ['username' => 'ocupado', 'avatar' => self::IMAGE_URL])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.username.0', 'Ese nombre de usuario ya está en uso.');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith([true], 'subida')]
    #[TestWith([false], 'por URL')]
    public function test_una_imagen_de_propuesta_con_demasiados_pixeles_se_rechaza_sin_crearla(bool $uploaded): void
    {
        $this->actingAsUser();

        $this->postJson('/api/proposals', $this->proposalPayload($this->hugeImage($uploaded)))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details.image_path.0', self::MESSAGE);

        $this->assertSame(0, Proposal::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[TestWith([true], 'subida')]
    #[TestWith([false], 'por URL')]
    public function test_editar_una_propuesta_con_una_imagen_de_demasiados_pixeles_se_rechaza_sin_cambiarla(bool $uploaded): void
    {
        $proposal = Proposal::factory()->create([
            'name' => 'Nombre anterior',
            'creator_id' => $this->actingAsUser()->id,
            'category_id' => $this->category->id,
        ]);

        $this->putJson("/api/proposals/{$proposal->id}", $this->proposalPayload($this->hugeImage($uploaded)))
            ->assertUnprocessable()
            ->assertJsonPath('error.details.image_path.0', self::MESSAGE);

        $this->assertSame('Nombre anterior', $proposal->fresh()->name);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_una_imagen_de_propuesta_normal_por_url_se_sigue_procesando(): void
    {
        $this->actingAsUser();
        $this->fakeRemoteImage($this->fakePng(300, 200));

        $this->postJson('/api/proposals', $this->proposalPayload(self::IMAGE_URL))
            ->assertCreated()
            ->assertJsonMissingPath('meta.images_failed');

        $images = Proposal::sole()->images;
        $this->assertCount(1, $images);
        $this->assertSame(300, $images[0]['meta']['width']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_el_tope_sale_de_la_configuracion(): void
    {
        config(['media.max_pixels' => 2_000_000]);
        $this->actingAsUser();

        $this->putJson('/api/profile', ['avatar' => UploadedFile::fake()->image('a.png', 1500, 1500)])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.avatar.0', 'La imagen tiene demasiados píxeles: el máximo es de 2 megapíxeles.');
    }

    public function test_perfil_y_propuestas_comparten_el_limite_por_minuto(): void
    {
        config(['kudos.image_uploads.per_minute' => 3]);
        $this->actingAsUser();

        $this->putJson('/api/profile', ['biography' => 'Uno'])->assertOk();
        $proposalId = $this->postJson('/api/proposals', $this->proposalPayload(null))->assertCreated()->json('data.id');
        $this->putJson("/api/proposals/{$proposalId}", ['name' => 'Tres'])->assertOk();

        $this->putJson('/api/profile', ['biography' => 'Cuatro'])
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'too_many_requests');
        $this->postJson('/api/proposals', $this->proposalPayload(null))->assertTooManyRequests();
        $this->putJson("/api/proposals/{$proposalId}", ['name' => 'Seis'])->assertTooManyRequests();
    }
}

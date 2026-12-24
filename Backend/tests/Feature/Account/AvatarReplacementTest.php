<?php

namespace Tests\Feature\Account;

use App\Jobs\ProcessUserAvatarJob;
use App\Services\Media\MediaManager;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\FakesRemoteImages;
use Tests\TestCase;

/**
 * Al guardar un avatar nuevo se borra el anterior, pero solo cuando el nuevo ya está guardado y solo si es un
 * fichero de la propia cuenta. Una URL que no se puede descargar da un error de validación y no cambia nada.
 */
class AvatarReplacementTest extends TestCase
{
    use FakesRemoteImages, RefreshDatabase;

    private const TEMP_PATH = 'temp_uploads/imagen.png';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_al_cambiar_el_avatar_se_borra_el_anterior(): void
    {
        $user = $this->actingAsUser();

        $this->putJson('/api/profile', ['avatar' => UploadedFile::fake()->image('a.png', 300, 200)])->assertOk();
        $first = $user->profile->fresh()->avatar;
        Storage::disk('public')->assertExists($first);

        $this->putJson('/api/profile', ['avatar' => UploadedFile::fake()->image('b.png', 300, 200)])->assertOk();
        $second = $user->profile->fresh()->avatar;

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);
        $this->assertSame([$second], Storage::disk('public')->allFiles("avatars/{$user->id}"));
    }

    public function test_si_falla_el_procesado_del_nuevo_no_se_borra_el_anterior(): void
    {
        $user = $this->actingAsUser();
        $previous = "avatars/{$user->id}/avatar-anterior.webp";
        Storage::disk('public')->put($previous, 'x');
        $user->profile->update(['avatar' => $previous]);
        Storage::disk('local')->put(self::TEMP_PATH, $this->fakePng());
        $this->mock(MediaManager::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('processAvatar')->once()->andThrow(new RuntimeException('No se pudo guardar')));

        try {
            app()->call([new ProcessUserAvatarJob($user, self::TEMP_PATH), 'handle']);
            $this->fail('El job debía propagar el fallo del guardado.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se pudo guardar', $e->getMessage());
        }

        Storage::disk('public')->assertExists($previous);
        $this->assertSame($previous, $user->profile->fresh()->avatar);
    }

    public function test_no_borra_un_avatar_que_no_esta_en_la_carpeta_de_la_cuenta(): void
    {
        $user = $this->actingAsUser();
        $foreign = 'avatars/otra-cuenta/avatar.webp';
        Storage::disk('public')->put($foreign, 'x');
        $user->profile->update(['avatar' => $foreign]);

        $this->putJson('/api/profile', ['avatar' => UploadedFile::fake()->image('a.png', 300, 200)])->assertOk();

        $this->assertNotSame($foreign, $user->profile->fresh()->avatar);
        Storage::disk('public')->assertExists($foreign);
    }

    public static function undownloadableUrls(): array
    {
        $response = fn (string $body, int $status, array $headers = []) => fn () => Http::response($body, $status, $headers);
        $unavailable = 'No se ha podido descargar la imagen de esa dirección. Comprueba que se abre en el navegador o sube el archivo.';
        $format = 'La dirección no lleva a una imagen jpeg, png o webp.';

        return [
            'esquema no admitido' => ['ftp://example.com/a.png', $response('', 200), 'La dirección de la imagen no es válida: debe empezar por http:// o https:// y no indicar un puerto.'],
            'el host no resuelve' => ['https://no-existe.test/a.png', $response('', 200), $unavailable],
            'el host no responde' => ['https://example.com/a.png', fn () => Http::failedConnection(), $unavailable],
            'error 404' => ['https://example.com/a.png', $response('', 404), $unavailable],
            'error 429' => ['https://example.com/a.png', $response('', 429), 'El servidor de la imagen ha limitado las peticiones. Inténtalo más tarde o sube el archivo.'],
            'una página web' => ['https://example.com/a.png', $response('<html>', 200, ['Content-Type' => 'text/html']), $format],
            'una página web declarada como png' => ['https://example.com/a.png', $response('<html>', 200, ['Content-Type' => 'image/png']), $format],
        ];
    }

    #[DataProvider('undownloadableUrls')]
    public function test_una_url_que_no_se_puede_descargar_da_un_error_de_validacion(string $url, Closure $response, string $message): void
    {
        $user = $this->actingAsUser();
        $previous = "avatars/{$user->id}/avatar-anterior.webp";
        $user->profile->update(['avatar' => $previous, 'biography' => 'Anterior']);
        $this->fakeHostResolver('8.8.8.8', ['no-existe.test' => 'no-existe.test']);
        Http::fake(['*' => $response()]);

        $this->putJson('/api/profile', ['biography' => 'Nueva', 'avatar' => $url])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.avatar', [$message]);

        $profile = $user->profile->fresh();
        $this->assertSame([$previous, 'Anterior'], [$profile->avatar, $profile->biography]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}

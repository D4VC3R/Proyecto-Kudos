<?php

namespace Tests\Feature\Account;

use App\Jobs\ProcessUserAvatarJob;
use App\Services\Media\MediaManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Concerns\FakesRemoteImages;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Al guardar un avatar nuevo se borra el anterior, pero solo cuando el nuevo ya está guardado y solo si es un
 * fichero de la propia cuenta.
 */
class AvatarReplacementTest extends TestCase
{
    use FakesRemoteImages, InteractsWithUsers, RefreshDatabase;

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
}

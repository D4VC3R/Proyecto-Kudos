<?php

namespace Tests\Feature\Soulmates;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Activar «Almas gemelas» y cambiar la fecha de nacimiento, que solo puede pasar de un grupo de edad al otro una vez.
 */
class SoulmatesAgeGroupTest extends TestCase
{
    use RefreshDatabase;

    private const ADULT = '1990-05-10';

    private const MINOR = '2010-05-10';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 12:00:00');
        $this->user = $this->actingAsUser();
        $this->user->profile->update(['birthdate' => self::ADULT, 'soulmates_enabled' => true]);
    }

    public function test_para_activarlo_hace_falta_la_fecha_de_nacimiento(): void
    {
        $this->user->profile->update(['birthdate' => null, 'soulmates_enabled' => false]);

        $this->save(['soulmates_enabled' => true])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.birthdate.0', 'Para activar «Almas gemelas» hace falta tu fecha de nacimiento.');
        $this->save(['soulmates_enabled' => true, 'birthdate' => self::MINOR])->assertOk()->assertJsonPath('data.soulmates_enabled', true);
    }

    public function test_corregir_la_fecha_en_el_mismo_grupo_no_cambia_nada(): void
    {
        $this->save(['birthdate' => '1985-01-01'])->assertOk()->assertJsonPath('data.soulmates_enabled', true);

        $this->assertNull($this->user->profile->fresh()->age_group_changed_at);
    }

    public function test_cambiar_de_grupo_lo_desactiva_y_solo_se_permite_una_vez(): void
    {
        // Aunque la petición lo mande activado, como haría un formulario con el perfil entero
        $this->save(['birthdate' => self::MINOR, 'soulmates_enabled' => true])->assertOk()->assertJsonPath('data.soulmates_enabled', false);
        $this->save(['soulmates_enabled' => true])->assertOk()->assertJsonPath('data.soulmates_enabled', true);

        $this->save(['birthdate' => self::ADULT])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['birthdate']]]);

        $this->assertSame(self::MINOR, $this->user->profile->fresh()->birthdate->toDateString());
        $this->save(['birthdate' => '2011-05-10'])->assertOk();
    }

    public function test_borrar_la_fecha_lo_desactiva_y_no_sirve_para_cambiar_de_grupo_otra_vez(): void
    {
        $this->save(['birthdate' => null])->assertOk()->assertJsonPath('data.soulmates_enabled', false);
        $this->save(['birthdate' => self::MINOR])->assertOk();
        $this->save(['birthdate' => null])->assertOk();

        $this->save(['birthdate' => self::ADULT])->assertUnprocessable();
        $this->save(['birthdate' => self::MINOR])->assertOk();
    }

    public function test_cumplir_18_no_es_un_cambio_de_grupo(): void
    {
        $this->user->profile->update(['birthdate' => '2008-12-23']);

        $this->travelTo('2026-12-23 12:00:00');
        $this->save(['birthdate' => '2008-12-01'])->assertOk()->assertJsonPath('data.soulmates_enabled', true);

        $this->assertNull($this->user->profile->fresh()->age_group_changed_at);
    }

    private function save(array $data): TestResponse
    {
        return $this->putJson('/api/profile', $data);
    }
}

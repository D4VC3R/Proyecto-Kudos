<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BrowsesAsFrontend;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Sesión opcional en las rutas públicas, con la cookie de sesión: actingAs($user, 'sanctum') ya cambia el
 * guard por defecto a sanctum y taparía el fallo. El listado y el detalle de ítems están en SessionLoginTest.
 */
class OptionalAuthTest extends TestCase
{
    use BrowsesAsFrontend, CreatesItems, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFrontendSession();
    }

    public function test_un_admin_lista_los_comentarios_de_un_item_inactivo(): void
    {
        $this->createAdmin(['email' => 'admin@kudos.test']);
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);
        $jar = $this->loginFromFrontend('admin@kudos.test');

        $this->browse('GET', "/api/items/{$item->id}/comments", $jar)->assertOk();
    }

    public function test_un_invitado_no_lista_los_comentarios_de_un_item_inactivo(): void
    {
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);

        $this->getJson("/api/items/{$item->id}/comments")->assertForbidden();
    }

    public function test_el_ranking_de_usuarios_trae_mi_posicion(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);
        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->browse('GET', '/api/users/ranking', $jar)
            ->assertOk()
            ->assertJsonPath('meta.my_position.user_id', $user->id);
    }

    public function test_una_peticion_con_un_token_bearer_es_anonima(): void
    {
        $this->withToken('1|secreto')->getJson('/api/profile')->assertUnauthorized();
        $this->withToken('1|secreto')->getJson('/api/users/ranking')
            ->assertOk()
            ->assertJsonPath('meta.my_position', null);
    }
}

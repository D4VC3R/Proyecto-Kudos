<?php

namespace Tests\Feature\Lists;

use App\Models\UserList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Slugs de las listas: sufijo numérico ante títulos repetidos y valor de reserva si no hay letras.
 */
class UserListSlugTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_dos_listas_con_el_mismo_titulo_tienen_sufijo(): void
    {
        $first = UserList::factory()->create(['title' => 'Mi lista']);
        $this->assertSame('mi-lista', $first->slug);

        // La borrada sigue ocupando el slug porque el índice único la incluye.
        $first->delete();

        $second = UserList::factory()->create(['title' => 'Mi lista']);
        $this->assertSame('mi-lista-2', $second->slug);
    }

    public function test_un_titulo_sin_letras_usa_lista(): void
    {
        $list = UserList::factory()->create(['title' => '!!!']);

        $this->assertSame('lista', $list->slug);
    }
}

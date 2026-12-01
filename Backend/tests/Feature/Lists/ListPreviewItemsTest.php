<?php

namespace Tests\Feature\Lists;

use App\Models\Item;
use App\Models\ListItem;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Vista previa de ítems en los índices de listas (Mis listas y perfil público): las primeras entradas visibles,
 * en orden de posición, sin una consulta por lista.
 */
class ListPreviewItemsTest extends TestCase
{
    use CreatesItems, InteractsWithUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function addEntry(UserList $list, Item $item, int $position, ?string $note = null): ListItem
    {
        $entry = ListItem::factory()->create([
            'list_id' => $list->id,
            'item_id' => $item->id,
            'position' => $position,
            'note' => $note,
        ]);
        $list->update(['items_count' => $list->listItems()->count()]);

        return $entry;
    }

    /**
     * Número de consultas de una petición, con la caché vacía para que todas las mediciones sigan el mismo camino.
     */
    private function countQueries(callable $request): int
    {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $request();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function profileUser(): User
    {
        $user = User::factory()->create(['name' => 'Ana', 'email_verified_at' => now()]);
        $user->forceFill(['username' => 'ana_99'])->save();
        $user->profile->update(['is_public' => true]);

        return $user;
    }

    public function test_el_indice_trae_como_mucho_cuatro_entradas_por_lista_en_orden_de_posicion(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();
        $list = UserList::factory()->create(['user_id' => $user->id]);

        $first = null;
        foreach ([5, 3, 1, 6, 2, 4] as $position) {
            $item = $this->createItem($category);
            $this->addEntry($list, $item, $position);
            if ($position === 1) {
                $first = $item;
            }
        }

        $this->getJson('/api/profile/lists')
            ->assertOk()
            ->assertJsonPath('data.0.items.*.position', [1, 2, 3, 4])
            ->assertJsonPath('data.0.items_count', 6)
            ->assertJsonPath('data.0.items.0.item.id', $first->id)
            ->assertJsonPath('data.0.items.0.item.category.slug', 'peliculas')
            ->assertJsonStructure(['data' => [['items' => [['item' => ['images']]]]]]);
    }

    public function test_la_vista_previa_omite_los_items_que_no_se_pueden_mostrar(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();
        $inactiveCategory = $this->createCategory('series', 'Series');
        $inactiveCategory->update(['is_active' => false]);
        $list = UserList::factory()->create(['user_id' => $user->id]);

        $this->addEntry($list, $this->createItem($category, ['status' => Item::STATUS_INACTIVE]), 1);
        $deleted = $this->createItem($category);
        $this->addEntry($list, $deleted, 2);
        $deleted->delete();
        $this->addEntry($list, $this->createItem($inactiveCategory), 3);
        $this->addEntry($list, $this->createItem($category), 4);
        $this->addEntry($list, $this->createItem($category), 5);

        $this->getJson('/api/profile/lists')
            ->assertOk()
            ->assertJsonPath('data.0.items.*.position', [4, 5]);
    }

    public function test_una_lista_sin_items_trae_items_vacio(): void
    {
        $user = $this->actingAsUser();
        UserList::factory()->create(['user_id' => $user->id]);

        $this->getJson('/api/profile/lists')
            ->assertOk()
            ->assertJsonPath('data.0.items', []);
    }

    public function test_el_indice_hace_las_mismas_consultas_con_una_lista_que_con_cuatro(): void
    {
        $user = $this->actingAsUser();
        $category = $this->createCategory();

        $fill = function () use ($user, $category): void {
            $list = UserList::factory()->create(['user_id' => $user->id]);
            foreach (range(1, 5) as $position) {
                $this->addEntry($list, $this->createItem($category), $position);
            }
        };

        $fill();
        // Calentamiento: la primera petición carga los roles del usuario autenticado una sola vez.
        $this->getJson('/api/profile/lists')->assertOk();

        $few = $this->countQueries(fn () => $this->getJson('/api/profile/lists')->assertOk());

        $fill();
        $fill();
        $fill();

        $many = $this->countQueries(function () {
            $this->getJson('/api/profile/lists')->assertOk()->assertJsonCount(4, 'data');
        });

        $this->assertSame($few, $many);
    }

    public function test_el_perfil_publico_trae_la_vista_previa_de_sus_listas(): void
    {
        $user = $this->profileUser();
        $category = $this->createCategory();
        $list = UserList::factory()->create(['user_id' => $user->id, 'visibility' => UserList::VISIBILITY_PUBLIC]);

        foreach (range(1, 5) as $position) {
            $this->addEntry($list, $this->createItem($category), $position);
        }

        $this->getJson('/api/users/ana_99')
            ->assertOk()
            ->assertJsonCount(4, 'data.lists.0.items')
            ->assertJsonPath('data.lists.0.items.0.position', 1);
    }
}

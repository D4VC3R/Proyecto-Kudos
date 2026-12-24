<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * «Qué opinan los tuyos»: la media anónima de las personas afines y la nota de cada conexión que lo permite.
 */
class CircleRatingsTest extends TestCase
{
    use CreatesConversations, CreatesItems, RefreshDatabase;

    private Item $item;

    private User $ana;

    private User $berto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->item = $this->createItem($this->createCategory());
        $this->ana = $this->person('ana');
        $this->berto = $this->person('berto');
        $this->connected($this->ana, $this->berto);
        $this->berto->profile->update(['ratings_visible_to_connections' => true]);
    }

    public function test_la_media_necesita_cinco_personas_afines_y_no_dice_quienes_ni_cuantas(): void
    {
        $this->affinePeople(90, 80, 60, 60);
        $this->wants($this->affinePerson());
        // Sin afinidad con Ana, su nota no cuenta.
        $this->rate(User::factory()->create(), 10);
        $this->ratings()->assertExactJson(['data' => ['affinity_rating' => null, 'connections' => []]]);

        $this->affinePerson(60);
        $this->ratings()->assertExactJson(['data' => ['affinity_rating' => 70, 'connections' => []]]);
    }

    public function test_la_media_se_redondea_a_multiplos_de_cinco(): void
    {
        // 77
        $this->affinePeople(90, 80, 60, 60, 95);
        $this->ratings()->assertJsonPath('data.affinity_rating', 75);

        // 78,33
        $this->affinePerson(85);
        $this->ratings()->assertJsonPath('data.affinity_rating', 80);
    }

    /**
     * @return array<string, array{Closure(self, User): mixed}>
     */
    public static function exclusions(): array
    {
        return [
            'la ha bloqueado' => [fn (self $test, User $person) => $test->block($test->ana, $person)],
            'le ha bloqueado' => [fn (self $test, User $person) => $test->block($person, $test->ana)],
            'está baneada' => [fn (self $test, User $person) => $person->forceFill(['is_banned' => true, 'banned_until' => null])->save()],
        ];
    }

    #[DataProvider('exclusions')]
    public function test_la_media_no_cuenta_a_bloqueadas_ni_baneadas(Closure $exclude): void
    {
        $person = $this->affinePerson(90);
        $this->affinePeople(90, 90, 90, 90);
        $this->ratings()->assertJsonPath('data.affinity_rating', 90);

        $exclude($this, $person);

        $this->ratings()->assertJsonPath('data.affinity_rating', null);
    }

    public function test_salen_con_su_nombre_las_notas_de_las_conexiones_que_lo_permiten(): void
    {
        $this->rate($this->berto, 85);
        $carla = $this->person('carla');
        $this->connected($this->ana, $carla);
        $this->rate($carla, 30);
        // Con el ajuste, pero sin conexión.
        $diego = $this->person('diego');
        $diego->profile->update(['ratings_visible_to_connections' => true]);
        $this->rate($diego, 70);

        $this->ratings()->assertExactJson(['data' => [
            'affinity_rating' => null,
            'connections' => [[
                'person' => ['id' => $this->berto->id, 'name' => 'berto', 'username' => 'berto', 'avatar' => null],
                'rating' => 85,
            ]],
        ]]);
    }

    public function test_querer_ver_un_titulo_no_se_cuenta_a_las_conexiones(): void
    {
        $this->wants($this->berto);

        $this->ratings()->assertJsonPath('data.connections', []);
    }

    /**
     * Ana conoce la nota de Berto: si contara también en la media, podría despejar la de las otras personas.
     */
    public function test_quien_sale_con_su_nombre_no_cuenta_en_la_media(): void
    {
        $this->affine($this->ana, $this->berto);
        $this->rate($this->berto, 100);
        $this->affinePeople(50, 50, 50, 50);
        $this->ratings()->assertJsonPath('data.affinity_rating', null)->assertJsonCount(1, 'data.connections');

        $this->affinePerson(50);
        $this->ratings()->assertJsonPath('data.affinity_rating', 50)->assertJsonCount(1, 'data.connections');
    }

    /**
     * @return array<string, array{Closure(self): mixed}> lo que hace Berto.
     */
    public static function endings(): array
    {
        return [
            'rompe la conexión' => [fn (self $test) => $test->as($test->berto)->deleteJson("/api/connections/{$test->ana->id}")->assertOk()],
            'bloquea' => [fn (self $test) => $test->as($test->berto)->postJson("/api/profile/blocks/{$test->ana->id}")->assertOk()],
            'apaga el ajuste' => [fn (self $test) => $test->as($test->berto)->putJson('/api/profile', ['ratings_visible_to_connections' => false])->assertOk()],
            'es baneado' => [fn (self $test) => $test->berto->forceFill(['is_banned' => true, 'banned_until' => null])->save()],
        ];
    }

    #[DataProvider('endings')]
    public function test_la_nota_de_una_conexion_se_oculta_al_momento(Closure $end): void
    {
        $this->rate($this->berto, 90);
        $this->ratings()->assertJsonCount(1, 'data.connections');

        $end($this);

        $this->ratings()->assertJsonPath('data.connections', []);
    }

    public function test_sin_sesion_responde_401_y_la_ficha_no_cambia(): void
    {
        $this->rate($this->berto, 90);

        $this->getJson("/api/items/{$this->item->id}/circle-ratings")->assertUnauthorized();
        $this->as($this->ana)->getJson("/api/items/{$this->item->id}")->assertOk()
            ->assertJsonMissingPath('data.affinity_rating')
            ->assertJsonMissingPath('data.connections');
    }

    public function test_un_titulo_inactivo_no_se_puede_consultar(): void
    {
        $this->item->update(['status' => Item::STATUS_INACTIVE]);

        $this->as($this->ana)->getJson("/api/items/{$this->item->id}/circle-ratings")->assertForbidden();
    }

    private function ratings(): TestResponse
    {
        return $this->as($this->ana)->getJson("/api/items/{$this->item->id}/circle-ratings")->assertOk();
    }

    private function rate(User $user, int $rating): void
    {
        Vote::factory()->byUser($user)->forItem($this->item)->rated($rating)->create();
    }

    private function wants(User $user): void
    {
        Vote::factory()->byUser($user)->forItem($this->item)->want()->create();
    }

    /** Persona afín a Ana, con su nota si se indica. */
    private function affinePerson(?int $rating = null): User
    {
        $person = User::factory()->create();
        $this->affine($this->ana, $person);
        if ($rating !== null) {
            $this->rate($person, $rating);
        }

        return $person;
    }

    private function affinePeople(int ...$ratings): void
    {
        foreach ($ratings as $rating) {
            $this->affinePerson($rating);
        }
    }

    private function block(User $blocker, User $blocked): void
    {
        DB::table('user_blocks')->insert(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id, 'created_at' => now()]);
    }
}

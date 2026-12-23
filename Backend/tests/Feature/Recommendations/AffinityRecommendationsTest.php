<?php

namespace Tests\Feature\Recommendations;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Fila "A tus almas gemelas les encanta…" de GET /api/recommendations. Nadie tiene activado «Almas gemelas».
 */
class AffinityRecommendationsTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /**
     * Crea una persona afín al usuario que ha puntuado esos ítems.
     *
     * @param  array<int, Item>  $items
     */
    private function affinePerson(User $user, array $items, int $percentage = 80, float $score = 9): User
    {
        $person = User::factory()->create();
        DB::table('user_affinities')->insert([
            'user_id' => $user->id, 'affine_user_id' => $person->id,
            'percentage' => $percentage, 'common' => 5, 'calculated_at' => now(),
        ]);
        foreach ($items as $item) {
            Vote::factory()->byUser($person)->forItem($item)->rated($score)->create();
        }

        return $person;
    }

    /**
     * IDs de la fila, o null si no sale.
     *
     * @return array<int, string>|null
     */
    private function row(): ?array
    {
        $group = collect($this->getJson('/api/recommendations')->assertOk()->json('data'))->firstWhere('reason', 'affinity');

        return $group ? array_column($group['items'], 'id') : null;
    }

    public function test_un_titulo_necesita_un_80_de_tres_personas_afines_y_la_respuesta_no_dice_cuantas_son(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $loved = $this->createItem($peliculas, ['name' => 'Les encanta']);
        $almost = $this->createItem($peliculas, ['name' => 'Por poco']);
        $this->createItem($peliculas, ['name' => 'Popular']);

        $this->affinePerson($user, [$loved, $almost], score: 8);
        $this->affinePerson($user, [$loved, $almost], score: 8);
        $this->affinePerson($user, [$almost], score: 7.9);
        // Le encanta, pero no es afín
        Vote::factory()->byUser(User::factory()->create())->forItem($almost)->rated(10)->create();
        $this->assertNull($this->row());

        $this->affinePerson($user, [$loved], score: 8);
        $response = $this->getJson('/api/recommendations')->assertOk()->assertJsonPath('meta', ['strategy' => 'popular']);

        $this->assertSame(['affinity', 'popular'], $response->json('data.*.reason'));
        $this->assertSame([$loved->id], $response->json('data.0.items.*.id'));
        $response->assertJsonPath('data.0.because', null)->assertJsonPath('data.0.items.0.can_vote', true);
        // Ni la fila ni sus ítems llevan nada que no lleve la de populares
        $this->assertSame(array_keys($response->json('data.1')), array_keys($response->json('data.0')));
        $this->assertSame(array_keys($response->json('data.1.items.0')), array_keys($response->json('data.0.items.0')));
    }

    public function test_el_minimo_se_cuenta_sin_las_personas_bloqueadas_ni_las_baneadas(): void
    {
        $user = $this->actingAsUser();
        $item = $this->createItem($this->createCategory());
        $people = array_map(fn () => $this->affinePerson($user, [$item]), range(1, 3));
        $this->assertSame([$item->id], $this->row());

        $block = fn (User $blocker, User $blocked) => DB::table('user_blocks')->insert([
            'blocker_id' => $blocker->id, 'blocked_id' => $blocked->id, 'created_at' => now(),
        ]);
        foreach ([[$user, $people[0]], [$people[0], $user]] as [$blocker, $blocked]) {
            $block($blocker, $blocked);
            $this->assertNull($this->row());
            DB::table('user_blocks')->delete();
        }

        $people[0]->forceFill(['is_banned' => true, 'banned_until' => null])->save();
        $this->assertNull($this->row());
        $people[0]->forceFill(['banned_until' => now()->subDay()])->save();
        $this->assertSame([$item->id], $this->row());
    }

    public function test_no_salen_los_titulos_con_voto_de_ningun_tipo_ni_los_que_no_se_recomiendan(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $inactiveCategory = $this->createCategory('libros', 'Libros');
        $new = $this->createItem($peliculas, ['name' => 'Nueva']);
        $voted = [];
        foreach (['vote' => 3, 'want' => null, 'not_interested' => null] as $type => $score) {
            $voted[] = $item = $this->createItem($peliculas, ['name' => $type]);
            Vote::factory()->byUser($user)->forItem($item)->create(['type' => $type, 'score' => $score]);
        }
        $hidden = [
            $this->createItem($peliculas, ['name' => 'Inactiva', 'status' => Item::STATUS_INACTIVE]),
            $this->createItem($peliculas, ['name' => 'Incompleta', 'images' => [], 'description' => 'Corta']),
            $this->createItem($inactiveCategory, ['name' => 'Libro']),
        ];
        $inactiveCategory->update(['is_active' => false]);
        foreach (range(1, 3) as $ignored) {
            $this->affinePerson($user, [$new, ...$voted, ...$hidden]);
        }

        $this->assertSame([$new->id], $this->row());
    }

    public function test_va_detras_de_los_similares_y_ningun_titulo_se_repite_entre_filas(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $genre = fn (string $genre) => ['attributes' => ['genres' => [$genre]]];
        $wanted = $this->createItem($peliculas, ['name' => 'Pendiente', ...$genre('Drama')]);
        $similar = $this->createItem($peliculas, ['name' => 'Similar', ...$genre('Drama')]);
        $loved = $this->createItem($peliculas, ['name' => 'Les encanta', ...$genre('Terror')]);
        $popular = $this->createItem($peliculas, ['name' => 'Popular', ...$genre('Comedia')]);
        Vote::factory()->byUser($user)->forItem($wanted)->create(['type' => Vote::TYPE_WANT, 'score' => null]);
        foreach (range(1, 3) as $ignored) {
            $this->affinePerson($user, [$similar, $loved]);
        }

        $response = $this->getJson('/api/recommendations')->assertOk();

        $this->assertSame(['wishlist', 'affinity', 'popular'], $response->json('data.*.reason'));
        $this->assertSame([[$similar->id], [$loved->id], [$popular->id]], array_map(
            fn (array $group) => array_column($group['items'], 'id'),
            $response->json('data')
        ));
    }

    public function test_pesa_la_afinidad_de_cada_persona_y_las_categorias_se_turnan(): void
    {
        $user = $this->actingAsUser();
        $peliculas = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');
        $peliculas->update(['sort_order' => 1]);
        $series->update(['sort_order' => 2]);
        [$first, $second, $third] = array_map(fn (int $i) => $this->createItem($peliculas, ['name' => "Película {$i}"]), [1, 2, 3]);
        $show = $this->createItem($series, ['name' => 'Serie']);

        // Tres personas muy afines pesan más que cuatro que lo son poco
        foreach (range(1, 3) as $ignored) {
            $this->affinePerson($user, [$first], 90);
            $this->affinePerson($user, [$second], 70);
        }
        foreach (range(1, 4) as $ignored) {
            $this->affinePerson($user, [$third, $show], 55);
        }

        $this->assertSame([$first->id, $show->id, $second->id, $third->id], $this->row());

        config(['discovery.recommendations.items_per_group' => 2]);
        $this->assertSame([$first->id, $show->id], $this->row());
    }
}

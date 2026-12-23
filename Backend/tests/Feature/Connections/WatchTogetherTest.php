<?php

namespace Tests\Feature\Connections;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesConversations;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * «Qué vemos juntos»: qué títulos salen y cuándo. La wishlist es privada: nada puede contar lo que solo está en una.
 */
class WatchTogetherTest extends TestCase
{
    use CreatesConversations, CreatesItems, RefreshDatabase;

    private Category $movies;

    private User $ana;

    private User $berto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->movies = $this->createCategory();
        $this->ana = $this->person('ana');
        $this->berto = $this->person('berto');
        $this->connected($this->ana, $this->berto);
        $this->ana->profile->update(['wishlist_matches_enabled' => true]);
        $this->berto->profile->update(['wishlist_matches_enabled' => true]);
    }

    public function test_el_ajuste_viene_apagado_y_se_guarda_con_el_perfil(): void
    {
        $user = $this->actingAsUser();
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.wishlist_matches_enabled', false);

        $this->putJson('/api/profile', ['wishlist_matches_enabled' => true])->assertOk()
            ->assertJsonPath('data.wishlist_matches_enabled', true);

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'wishlist_matches_enabled' => true]);
        $this->getJson('/api/profile/export')->assertOk()->assertJsonPath('data.profile.wishlist_matches_enabled', true);
    }

    public function test_las_dos_personas_ven_lo_que_esta_en_las_dos_wishlist_y_nada_de_lo_que_solo_esta_en_una(): void
    {
        $series = $this->createCategory('series', 'Series');
        $movie = $this->wantedBy($this->movies, $this->ana, $this->berto);
        $show = $this->wantedBy($series, $this->ana, $this->berto);
        // Con el mismo género que las coincidencias: encajarían como relleno.
        $this->wantedBy($this->movies, $this->ana);
        $this->wantedBy($this->movies, $this->berto);
        $rated = $this->wantedBy($this->movies, $this->ana);
        Vote::factory()->byUser($this->berto)->forItem($rated)->rated(9)->create();

        foreach ([[$this->ana, $this->berto], [$this->berto, $this->ana]] as [$user, $partner]) {
            $response = $this->watchTogether($user, $partner)->assertOk()
                ->assertJsonPath('meta.enabled', true)
                ->assertJsonPath('meta.partner.id', $partner->id)
                ->assertJsonPath('data.suggestions', []);
            $this->assertEqualsCanonicalizing([$movie->id, $show->id], $response->json('data.matches.*.id'));

            $this->getJson($this->url($partner).'?category=series')->assertOk()
                ->assertJsonPath('data.matches.*.id', [$show->id]);
        }

        $this->getJson($this->url($this->ana).'?category=no-existe')->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
    }

    public function test_con_pocas_coincidencias_se_completa_con_similares_que_no_ha_votado_ninguna(): void
    {
        config(['affinity.watch_together.fill_to' => 3]);
        $liked = $this->drama($this->movies);
        foreach ([$this->ana, $this->berto] as $user) {
            Vote::factory()->byUser($user)->forItem($liked)->rated(9)->create();
        }
        $new = $this->drama($this->movies);
        foreach ([Vote::TYPE_NOT_INTERESTED, Vote::TYPE_SKIP] as $type) {
            Vote::factory()->byUser($this->berto)->forItem($this->drama($this->movies))->create(['type' => $type, 'score' => null]);
        }
        // Lo que solo gusta a una no sirve de origen.
        $onlyAna = $this->drama($this->movies, 'Terror');
        Vote::factory()->byUser($this->ana)->forItem($onlyAna)->rated(10)->create();
        $this->drama($this->movies, 'Terror');

        $this->watchTogether($this->ana, $this->berto)->assertOk()
            ->assertJsonPath('data.matches', [])
            ->assertJsonPath('data.suggestions.*.id', [$new->id]);

        $this->drama($this->movies);
        $this->wantedBy($this->movies, $this->ana, $this->berto);
        cache()->flush();
        $this->getJson($this->url($this->berto))->assertJsonCount(1, 'data.matches')->assertJsonCount(2, 'data.suggestions');

        config(['affinity.watch_together.fill_to' => 1]);
        $this->getJson($this->url($this->berto))->assertJsonCount(1, 'data.matches')->assertJsonCount(0, 'data.suggestions');
    }

    public function test_lo_que_gusta_a_las_dos_no_deja_sin_similares_a_las_coincidencias(): void
    {
        config(['affinity.watch_together.seeds' => 1]);
        // Gusta a las dos, pero no tiene similares.
        $liked = $this->drama($this->movies, 'Terror');
        foreach ([$this->ana, $this->berto] as $user) {
            Vote::factory()->byUser($user)->forItem($liked)->rated(9)->create();
        }
        $this->wantedBy($this->movies, $this->ana, $this->berto);
        $new = $this->drama($this->movies);

        $this->watchTogether($this->ana, $this->berto)->assertJsonPath('data.suggestions.*.id', [$new->id]);
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function missingSettings(): array
    {
        return ['falta el de Ana' => [false, true], 'falta el de Berto' => [true, false], 'faltan los dos' => [false, false]];
    }

    #[DataProvider('missingSettings')]
    public function test_si_falta_el_ajuste_de_alguna_no_sale_nada_ni_se_dice_de_cual(bool $ana, bool $berto): void
    {
        $this->wantedBy($this->movies, $this->ana, $this->berto);
        $this->drama($this->movies);
        $this->ana->profile->update(['wishlist_matches_enabled' => $ana]);
        $this->berto->profile->update(['wishlist_matches_enabled' => $berto]);

        $this->watchTogether($this->ana, $this->berto)->assertOk()->assertExactJson([
            'data' => ['matches' => [], 'suggestions' => []],
            'meta' => [
                'partner' => ['id' => $this->berto->id, 'name' => 'berto', 'username' => 'berto', 'avatar' => null],
                'enabled' => false,
            ],
        ]);
    }

    /**
     * @return array<string, array{Closure(self): mixed}> lo que hace Berto.
     */
    public static function endings(): array
    {
        return [
            'rompe la conexión' => [fn (self $test) => $test->as($test->berto)->deleteJson("/api/connections/{$test->ana->id}")->assertOk()],
            'bloquea' => [fn (self $test) => $test->as($test->berto)->postJson("/api/profile/blocks/{$test->ana->id}")->assertOk()],
            'desactiva «Almas gemelas»' => [fn (self $test) => $test->as($test->berto)->putJson('/api/profile', ['soulmates_enabled' => false])->assertOk()],
        ];
    }

    #[DataProvider('endings')]
    public function test_sin_conexion_se_cierra_para_las_dos(Closure $end): void
    {
        $this->wantedBy($this->movies, $this->ana, $this->berto);
        $this->watchTogether($this->ana, $this->berto)->assertJsonCount(1, 'data.matches');

        $end($this);

        $this->watchTogether($this->ana, $this->berto)->assertNotFound();
        $this->watchTogether($this->berto, $this->ana)->assertNotFound();
    }

    public function test_nadie_sin_conexion_entra_aunque_tenga_el_ajuste(): void
    {
        $this->wantedBy($this->movies, $this->ana, $this->berto);
        $carla = $this->person('carla');
        $carla->profile->update(['wishlist_matches_enabled' => true]);

        $this->watchTogether($carla, $this->ana)->assertNotFound();
        $this->watchTogether($this->ana, $carla)->assertNotFound();
        $this->watchTogether($this->ana, $this->ana)->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url($this->ana))->assertUnauthorized();
    }

    private function url(User $partner): string
    {
        return "/api/connections/{$partner->id}/watch-together";
    }

    private function watchTogether(User $user, User $partner): TestResponse
    {
        return $this->as($user)->getJson($this->url($partner));
    }

    private function drama(Category $category, string $genre = 'Drama'): Item
    {
        return $this->createItem($category, ['attributes' => ['genres' => [$genre]], 'released_at' => null]);
    }

    private function wantedBy(Category $category, User ...$users): Item
    {
        $item = $this->drama($category);
        foreach ($users as $user) {
            Vote::factory()->byUser($user)->forItem($item)->create(['type' => Vote::TYPE_WANT, 'score' => null]);
        }

        return $item;
    }
}

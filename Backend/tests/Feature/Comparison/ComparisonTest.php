<?php

namespace Tests\Feature\Comparison;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * «Compara tus gustos»: enlace propio (/api/profile/comparison-link) y lo que enseña (GET /api/comparisons/{code}).
 */
class ComparisonTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private User $ana;

    private User $luis;

    private Category $peliculas;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create(['username' => 'ana', 'email' => 'ana@example.com']);
        $this->ana->profile->update(['avatar' => 'avatars/ana.webp', 'biography' => 'Cinéfila', 'city' => 'Madrid']);
        $this->luis = User::factory()->create(['username' => 'luis']);
        $this->peliculas = $this->createCategory();
        $this->url = '/api/comparisons/'.$this->ana->issueComparisonCode();
    }

    public function test_crear_otro_enlace_anula_el_anterior(): void
    {
        Sanctum::actingAs($this->luis);
        $this->getJson('/api/profile/comparison-link')->assertOk()->assertExactJson(['data' => ['code' => null]]);

        $first = $this->postJson('/api/profile/comparison-link')->assertCreated()->json('data.code');
        $second = $this->postJson('/api/profile/comparison-link')->assertCreated()->json('data.code');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{20}$/', $first);
        $this->assertNotSame($first, $second);
        $this->getJson('/api/profile/comparison-link')->assertJsonPath('data.code', $second);
        $this->getJson("/api/comparisons/{$first}")->assertNotFound();
        $this->getJson("/api/comparisons/{$second}")->assertOk();
    }

    public function test_el_enlace_propio_exige_sesion(): void
    {
        $this->getJson('/api/profile/comparison-link')->assertUnauthorized();
        $this->postJson('/api/profile/comparison-link')->assertUnauthorized();
        $this->deleteJson('/api/profile/comparison-link')->assertUnauthorized();
    }

    public function test_sin_sesion_solo_dice_quien_invita_y_cuantos_titulos_ha_valorado(): void
    {
        $this->rate($this->ana, $this->createItem($this->peliculas), 90);
        $this->rate($this->ana, $this->createItem($this->peliculas), 0);
        $this->want($this->ana, $this->createItem($this->peliculas));

        $this->getJson($this->url)->assertOk()->assertExactJson(['data' => [
            'inviter' => ['name' => 'ana', 'avatar' => 'avatars/ana.webp', 'rated_count' => 2],
            'is_owner' => false,
            'comparison' => null,
        ]]);
    }

    public function test_con_sesion_devuelve_la_afinidad_con_las_dos_notas(): void
    {
        $series = $this->createCategory('series', 'Series');
        $this->peliculas->update(['sort_order' => 1]);
        $series->update(['sort_order' => 2]);
        $match = $this->rateBoth(100, 85);
        $disagreement = $this->rateBoth(0, 70);
        $this->rateBoth(60, 60);
        $this->rateBoth(60, 60);
        $this->rateBoth(60, 60);
        $this->rateBoth(60, 60, $series);

        Sanctum::actingAs($this->luis);
        $response = $this->getJson($this->url)
            ->assertOk()
            ->assertJsonPath('data.is_owner', false)
            ->assertJsonPath('data.comparison.common', 6)
            ->assertJsonPath('data.comparison.missing', 0)
            ->assertJsonPath('data.comparison.categories.*.category.slug', ['peliculas', 'series'])
            ->assertJsonPath('data.comparison.categories.1.percentage', null)
            ->assertJsonPath('data.comparison.categories.1.missing', 4)
            ->assertJsonPath('data.comparison.matches.*.item.id', [$match->id])
            ->assertJsonPath('data.comparison.matches.0.inviter_rating', 100)
            ->assertJsonPath('data.comparison.matches.0.viewer_rating', 85)
            ->assertJsonPath('data.comparison.matches.0.item.user_vote.rating', 85)
            ->assertJsonPath('data.comparison.disagreements.*.item.id', [$disagreement->id])
            ->assertJsonPath('data.comparison.disagreements.0.inviter_rating', 0)
            ->assertJsonPath('data.comparison.disagreements.0.viewer_rating', 70)
            ->assertJsonPath('data.comparison.suggestions', []);

        $this->assertIsInt($response->json('data.comparison.percentage'));
        $this->assertIsInt($response->json('data.comparison.categories.0.percentage'));
        foreach ([$this->ana->id, 'ana@example.com', 'Cinéfila', 'Madrid'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
    }

    public function test_si_faltan_titulos_propone_los_populares_que_ha_valorado_quien_invita(): void
    {
        $this->rateBoth(70, 70);
        $popular = $this->createItem($this->peliculas, ['popularity' => 20]);
        $lessPopular = $this->createItem($this->peliculas, ['popularity' => 10]);
        $this->rate($this->ana, $popular, 13);
        $this->rate($this->ana, $lessPopular, 97);
        $this->want($this->ana, $this->createItem($this->peliculas, ['popularity' => 1000]));
        $dismissed = $this->createItem($this->peliculas, ['popularity' => 1000]);
        $this->rate($this->ana, $dismissed, 90);
        Vote::factory()->byUser($this->luis)->forItem($dismissed)->create(['type' => Vote::TYPE_NOT_INTERESTED, 'score' => null]);
        $this->createItem($this->peliculas, ['popularity' => 1000]);

        Sanctum::actingAs($this->luis);
        $response = $this->getJson($this->url)
            ->assertOk()
            ->assertJsonPath('data.comparison.percentage', null)
            ->assertJsonPath('data.comparison.missing', 4)
            ->assertJsonPath('data.comparison.suggestions.*.id', [$popular->id, $lessPopular->id])
            ->assertJsonPath('data.comparison.suggestions.0.can_vote', true);

        foreach ($response->json('data.comparison.suggestions') as $suggestion) {
            $this->assertArrayNotHasKey('user_vote', $suggestion);
            $this->assertArrayNotHasKey('inviter_rating', $suggestion);
        }
    }

    public function test_el_propio_enlace_no_compara(): void
    {
        $this->rate($this->ana, $this->createItem($this->peliculas), 90);

        Sanctum::actingAs($this->ana);

        $this->getJson($this->url)
            ->assertOk()
            ->assertJsonPath('data.is_owner', true)
            ->assertJsonPath('data.comparison', null);
    }

    public function test_un_enlace_anulado_o_de_una_cuenta_baneada_o_borrada_responde_como_uno_que_no_existe(): void
    {
        $unknown = $this->getJson('/api/comparisons/'.str_repeat('a', 20))->assertNotFound()->json();

        $this->ana->ban(true, null, 'Spam', $this->luis->id);
        $this->assertSame($unknown, $this->getJson($this->url)->assertNotFound()->json());
        $this->ana->unban();
        $this->getJson($this->url)->assertOk();

        Sanctum::actingAs($this->ana);
        $this->deleteJson('/api/profile/comparison-link')->assertOk();
        $this->assertSame($unknown, $this->getJson($this->url)->assertNotFound()->json());

        $code = $this->postJson('/api/profile/comparison-link')->json('data.code');
        $this->deleteJson('/api/profile', ['password' => 'password'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->assertSame($unknown, $this->getJson("/api/comparisons/{$code}")->assertNotFound()->json());
    }

    public function test_una_cuenta_baneada_no_puede_comparar(): void
    {
        $this->luis->ban(true, null, 'Spam', $this->ana->id);
        Sanctum::actingAs($this->luis);

        $this->getJson($this->url)->assertForbidden();
    }

    public function test_cada_persona_que_usa_el_enlace_cuenta_una_vez_al_dia(): void
    {
        $this->travelTo('2026-03-10 23:00:00');
        $this->getJson($this->url)->assertOk();
        Sanctum::actingAs($this->ana);
        $this->getJson($this->url)->assertOk();
        $this->assertDatabaseEmpty('comparison_uses');

        foreach ([$this->luis, $this->luis, User::factory()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson($this->url)->assertOk();
        }
        $this->travelTo('2026-03-11 00:00:00');
        $this->getJson($this->url)->assertOk();

        $this->assertSame(
            ['2026-03-10' => 2, '2026-03-11' => 1],
            DB::table('comparison_uses')->orderBy('day')->pluck('uses', 'day')->all()
        );
    }

    public function test_si_falla_el_recuento_la_comparacion_se_ve_igual(): void
    {
        Schema::drop('comparison_uses');
        Sanctum::actingAs($this->luis);

        $this->getJson($this->url)->assertOk();
    }

    private function rateBoth(int $ratingOfAna, int $ratingOfLuis, ?Category $category = null): Item
    {
        $item = $this->createItem($category ?? $this->peliculas);
        $this->rate($this->ana, $item, $ratingOfAna);
        $this->rate($this->luis, $item, $ratingOfLuis);

        return $item;
    }

    private function rate(User $user, Item $item, int $rating): void
    {
        Vote::factory()->byUser($user)->forItem($item)->create(['rating' => $rating]);
    }

    private function want(User $user, Item $item): void
    {
        Vote::factory()->byUser($user)->forItem($item)->create(['type' => Vote::TYPE_WANT, 'score' => null]);
    }
}

<?php

namespace Tests\Feature\Social;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Curiosidades de los usuarios (GET /api/users/ranking/curiosities).
 */
class UserCuriositiesTest extends TestCase
{
    use CountsQueries, CreatesItems, RefreshDatabase;

    private const URL = '/api/users/ranking/curiosities';

    private Category $movies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-15 12:00:00');
        config(['kudos.curiosities.user_average_min_ratings' => 2]);
        $this->movies = $this->createCategory(attrs: ['sort_order' => 1]);
    }

    private function person(string $username, array $attrs = []): User
    {
        return User::factory()->publicProfile()->create(['username' => $username, ...$attrs]);
    }

    /** Valora con esas notas tantos títulos nuevos como notas. */
    private function rate(User $user, array $ratings, ?Category $category = null, array $attrs = []): void
    {
        foreach ($ratings as $rating) {
            Vote::factory()->byUser($user)->rated($rating)->forItem($this->createItem($category ?? $this->movies))->create($attrs);
        }
    }

    private function curiosities(string $key): Collection
    {
        return collect($this->getJson(self::URL)->assertOk()->json('data'))->where('key', $key)->values();
    }

    /** Nombre y valor de una curiosidad, o `null` si no sale. */
    private function winner(string $key): ?array
    {
        $curiosity = $this->curiosities($key)->first();

        return $curiosity === null ? null : [$curiosity['user']['name'], $curiosity['value']];
    }

    public function test_da_quien_mas_ha_valorado_en_cada_categoria_activa(): void
    {
        $series = $this->createCategory('series', 'Series', ['sort_order' => 0]);
        $hidden = $this->createCategory('ocultas', 'Ocultas', ['is_active' => false]);
        $ana = $this->person('ana');
        $berto = $this->person('berto');
        $this->rate($ana, [50, 60, 70]);
        $this->rate($berto, [50]);
        $this->rate($berto, [80, 90], $series);
        $this->rate($berto, [80], $hidden);

        $curiosities = $this->curiosities('most_ratings_in_category');

        $this->assertSame(
            [['series', 'berto', 2], ['peliculas', 'ana', 3]],
            $curiosities->map(fn (array $row) => [$row['category']['slug'], $row['user']['name'], $row['value']])->all(),
        );
        $this->assertSame([
            'key' => 'most_ratings_in_category',
            'value' => 3,
            'unit' => 'ratings',
            'category' => $this->movies->only(['id', 'name', 'slug', 'icon']),
            'user' => ['id' => $ana->id, 'name' => 'ana', 'username' => 'ana', 'avatar' => $ana->profile->avatar],
        ], $curiosities[1]);
    }

    public function test_solo_cuentan_los_votos_con_nota_de_titulos_que_se_pueden_ver(): void
    {
        $ana = $this->person('ana');
        $berto = $this->person('berto');
        $this->rate($ana, [50]);
        Vote::factory()->byUser($berto)->want()->count(2)->create(['item_id' => fn () => $this->createItem($this->movies)->id]);
        Vote::factory()->byUser($berto)->count(2)->create([
            'item_id' => fn () => $this->createItem($this->movies, ['status' => Item::STATUS_INACTIVE])->id,
        ]);

        $this->assertSame(['ana', 1], $this->winner('most_ratings_in_category'));
        $this->assertSame(['ana', 1], $this->winner('most_ratings_this_month'));
    }

    public function test_da_quien_mas_ha_valorado_este_mes_sin_contar_lo_importado(): void
    {
        $this->rate($this->person('ana'), [50, 50, 50], attrs: ['updated_at' => '2026-02-28 23:59:59']);
        $this->rate($this->person('berto'), [50, 50], attrs: ['updated_at' => '2026-03-01 00:00:00']);
        $this->rate($this->person('carla'), [50, 50, 50], attrs: ['imported_at' => now()]);

        $this->assertSame(['berto', 2], $this->winner('most_ratings_this_month'));
    }

    public function test_da_las_medias_mas_alta_y_mas_baja_de_quienes_llegan_al_minimo_de_notas(): void
    {
        $this->rate($this->person('ana'), [90, 85, 85]);
        $this->rate($this->person('berto'), [20, 31]);
        $this->rate($this->person('carla'), [100]);
        $this->rate($this->person('dario'), [0]);

        $this->assertSame(['ana', 86.7], $this->winner('highest_average'));
        $this->assertSame(['berto', 25.5], $this->winner('lowest_average'));
    }

    public function test_sin_nadie_con_quien_comparar_no_da_la_media_mas_baja(): void
    {
        $this->rate($this->person('ana'), [90, 80]);

        $this->assertNotNull($this->winner('highest_average'));
        $this->assertNull($this->winner('lowest_average'));
    }

    public function test_da_quien_mas_resenas_ha_escrito_sin_contar_ocultas_ni_comentarios_sueltos(): void
    {
        $ana = $this->person('ana');
        $berto = $this->person('berto');
        $review = function (User $user, array $attrs = []) {
            $vote = Vote::factory()->byUser($user)->forItem($this->createItem($this->movies))->create();
            ItemComment::factory()->create(['user_id' => $user->id, 'item_id' => $vote->item_id, 'vote_id' => $vote->id, ...$attrs]);
        };
        $review($ana);
        $review($berto, ['is_hidden' => true]);
        $review($berto, ['deleted_at' => now()]);
        ItemComment::factory()->count(2)->create(['user_id' => $berto->id, 'item_id' => $this->createItem($this->movies)->id]);

        $this->assertSame(['ana', 1], $this->winner('most_reviews'));
    }

    public function test_da_quien_suma_mas_me_gusta_en_sus_listas_publicas(): void
    {
        $ana = $this->person('ana');
        $berto = $this->person('berto');
        UserList::factory()->public()->count(2)->create(['user_id' => $ana->id, 'likes_count' => 3]);
        UserList::factory()->public()->create(['user_id' => $berto->id, 'likes_count' => 5]);
        UserList::factory()->create(['user_id' => $berto->id, 'likes_count' => 5]);
        UserList::factory()->editorial()->create(['user_id' => $berto->id, 'likes_count' => 5]);

        $this->assertSame(['ana', 6], $this->winner('most_list_likes'));
    }

    public function test_da_las_propuestas_aceptadas_y_la_racha_mas_larga(): void
    {
        $this->person('ana', ['creations_accepted' => 4, 'max_login_streak_count' => 3]);
        $this->person('berto', ['creations_accepted' => 2, 'max_login_streak_count' => 9]);

        $this->assertSame(['ana', 4], $this->winner('most_accepted_proposals'));
        $this->assertSame(['berto', 9], $this->winner('longest_streak'));
    }

    public function test_sin_datos_suficientes_no_devuelve_ninguna(): void
    {
        $this->person('ana', ['creations_accepted' => 0, 'max_login_streak_count' => 1]);
        UserList::factory()->public()->create(['likes_count' => 0]);

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_a_igualdad_sale_la_cuenta_mas_antigua(): void
    {
        $this->rate($this->person('reciente', ['created_at' => now()->subDay()]), [70, 70]);
        $this->rate($this->person('antigua', ['created_at' => now()->subYear()]), [70, 70]);

        foreach (['most_ratings_in_category', 'most_ratings_this_month', 'highest_average'] as $key) {
            $this->assertSame('antigua', $this->winner($key)[0], $key);
        }
    }

    public function test_no_salen_los_perfiles_privados_ni_las_cuentas_suspendidas(): void
    {
        $attrs = ['creations_accepted' => 9, 'max_login_streak_count' => 9];
        $private = User::factory()->create($attrs);
        $banned = $this->person('suspendida', [...$attrs, 'is_banned' => true, 'banned_until' => now()->addDay()]);
        foreach ([$private, $banned] as $user) {
            $this->rate($user, [10, 100]);
        }

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_quien_oculta_su_perfil_deja_de_salir_sin_esperar_a_la_cache(): void
    {
        $ana = $this->person('ana', ['creations_accepted' => 4]);
        $this->assertSame(['ana', 4], $this->winner('most_accepted_proposals'));

        $ana->profile->update(['is_public' => false]);

        $this->assertNull($this->winner('most_accepted_proposals'));
    }

    public static function directions(): array
    {
        return ['mira quien bloqueó' => [true], 'mira la persona bloqueada' => [false]];
    }

    #[DataProvider('directions')]
    public function test_con_un_bloqueo_no_sale_la_curiosidad(bool $viewerBlocks): void
    {
        $ana = $this->person('ana');
        $berto = $this->person('berto', ['creations_accepted' => 4]);
        $this->person('carla', ['max_login_streak_count' => 5]);
        // Llena la caché: el bloqueo se aplica fuera de ella.
        $this->assertSame(['berto', 4], $this->winner('most_accepted_proposals'));

        [$blocker, $blocked] = $viewerBlocks ? [$ana, $berto] : [$berto, $ana];
        $this->actingAs($blocker, 'sanctum')->postJson("/api/profile/blocks/{$blocked->id}")->assertOk();
        $this->actingAs($ana, 'sanctum');

        $this->assertNull($this->winner('most_accepted_proposals'));
        $this->assertSame(['carla', 5], $this->winner('longest_streak'));
    }

    public function test_hace_las_mismas_consultas_con_pocas_y_con_muchas_curiosidades(): void
    {
        $this->rate($this->person('ana'), [70]);
        $few = $this->countColdQueries(fn () => $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data'));

        foreach (range(1, 4) as $n) {
            $category = $this->createCategory("categoria-{$n}", "Categoría {$n}");
            $this->rate($this->person("persona_{$n}", ['creations_accepted' => $n]), [70, 80], $category);
        }
        $many = $this->countColdQueries(fn () => $this->getJson(self::URL)->assertOk()->assertJsonCount(8, 'data'));

        $this->assertSame($few, $many);
    }
}

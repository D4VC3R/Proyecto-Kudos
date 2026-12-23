<?php

namespace Tests\Feature\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * ADN cultural: GET /api/profile/dna y su apartado del perfil público.
 */
class CulturalDnaTest extends TestCase
{
    use CreatesItems, InteractsWithUsers, RefreshDatabase;

    private function rate(User $user, Category $category, int $rating, array $attrs = []): Item
    {
        $item = $this->createItem($category, ['released_at' => null, 'attributes' => [], ...$attrs]);
        Vote::factory()->byUser($user)->forItem($item)->rated($rating / 10)->create();

        return $item;
    }

    private function rateMany(User $user, Category $category, int $count, int $rating, array $attrs = []): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->rate($user, $category, $rating, $attrs);
        }
    }

    public function test_el_adn_exige_sesion(): void
    {
        $this->getJson('/api/profile/dna')->assertUnauthorized();
    }

    public function test_con_menos_de_10_titulos_valorados_solo_dice_cuantos_faltan(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 8, 90, ['attributes' => ['genres' => ['Drama']], 'vote_avg' => 5, 'vote_count' => 9]);
        $this->rate($user, $movies, 90, ['status' => Item::STATUS_INACTIVE]);
        Vote::factory()->byUser($user)->forItem($this->createItem($movies))->create(['type' => Vote::TYPE_WANT, 'score' => null]);

        $this->getJson('/api/profile/dna')->assertOk()->assertExactJson(['data' => [
            'rated' => 8,
            'missing' => 2,
            'categories' => [],
            'genres' => [],
            'decade' => null,
            'community' => null,
            'contrarian' => null,
        ]]);
    }

    public function test_el_reparto_por_categoria_va_de_mas_a_menos_titulos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $games = $this->createCategory('videojuegos', 'Videojuegos');
        $this->rateMany($user, $movies, 4, 70);
        $this->rateMany($user, $games, 8, 70);

        $this->getJson('/api/profile/dna')
            ->assertOk()
            ->assertJsonPath('data.rated', 12)
            ->assertJsonPath('data.missing', 0)
            ->assertJsonPath('data.categories.*.category.slug', ['videojuegos', 'peliculas'])
            ->assertJsonPath('data.categories.*.titles', [8, 4])
            ->assertJsonPath('data.categories.*.percentage', [67, 33]);
    }

    public function test_los_generos_favoritos_salen_de_la_nota_media_reducida_por_el_numero_de_titulos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        // Reducidas: Drama 60 + 25·10/15 = 76,7; Terror 60 + 40·2/7 = 71,4; Comedia 60 + 5·12/17 = 63,5.
        $this->rateMany($user, $movies, 2, 100, ['attributes' => ['genres' => ['Terror']]]);
        $this->rateMany($user, $movies, 10, 85, ['attributes' => ['genres' => ['Drama']]]);
        $this->rateMany($user, $movies, 12, 65, ['attributes' => ['genres' => ['Comedia']]]);
        // Ni un único título ni un género que no gusta.
        $this->rate($user, $movies, 100, ['attributes' => ['genres' => ['Western']]]);
        $this->rateMany($user, $movies, 15, 40, ['attributes' => ['genres' => ['Bélica']]]);

        $response = $this->getJson('/api/profile/dna')->assertOk();

        $this->assertEquals([
            ['name' => 'Drama', 'titles' => 10, 'average' => 85],
            ['name' => 'Terror', 'titles' => 2, 'average' => 100],
            ['name' => 'Comedia', 'titles' => 12, 'average' => 65],
        ], $response->json('data.genres'));
    }

    public function test_salen_como_mucho_5_generos(): void
    {
        $user = $this->actingAsUser();
        $this->rateMany($user, $this->createCategory(), 10, 80, ['attributes' => ['genres' => ['A', 'B', 'C', 'D', 'E', 'F']]]);

        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.genres.*.name', ['A', 'B', 'C', 'D', 'E']);
    }

    public function test_la_decada_preferida_usa_la_fecha_o_el_ano_de_la_ficha(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 3, 90, ['released_at' => '1994-05-01']);
        $this->rateMany($user, $movies, 3, 80, ['attributes' => ['year' => 1999]]);
        $this->rateMany($user, $movies, 6, 70, ['released_at' => '2015-05-01']);

        $response = $this->getJson('/api/profile/dna')->assertOk();

        $this->assertEquals(['year' => 1990, 'titles' => 6, 'average' => 85], $response->json('data.decade'));
    }

    public function test_sin_generos_ni_fechas_ni_votos_de_la_comunidad_esos_apartados_no_salen(): void
    {
        $user = $this->actingAsUser();
        $this->rateMany($user, $this->createCategory('destinos', 'Destinos'), 10, 90, ['vote_avg' => 2, 'vote_count' => 4]);

        $this->getJson('/api/profile/dna')
            ->assertOk()
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.genres', [])
            ->assertJsonPath('data.decade', null)
            ->assertJsonPath('data.community', null)
            ->assertJsonPath('data.contrarian', null);
    }

    public function test_compara_la_nota_media_con_la_de_la_comunidad_en_los_mismos_titulos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 5, 60, ['vote_avg' => 7.5, 'vote_count' => 5]);
        // Sin votos suficientes de la comunidad: no cuentan en ninguna de las dos medias.
        $this->rateMany($user, $movies, 5, 100, ['vote_avg' => 1, 'vote_count' => 4]);

        $response = $this->getJson('/api/profile/dna')->assertOk();

        $this->assertEquals(
            ['average' => 60, 'community_average' => 75, 'titles' => 5, 'verdict' => 'stricter'],
            $response->json('data.community'),
        );
    }

    public function test_dice_si_puntuas_mas_alto_o_parecido_a_la_comunidad(): void
    {
        $movies = $this->createCategory();

        foreach (['more_generous' => 84, 'similar' => 83] as $verdict => $rating) {
            $user = $this->actingAsUser();
            $this->rateMany($user, $movies, 10, $rating, ['vote_avg' => 8, 'vote_count' => 5]);

            $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.community.verdict', $verdict);
        }
    }

    public function test_la_opinion_a_contracorriente_es_la_mas_alejada_de_la_media_con_5_votos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 8, 80, ['vote_avg' => 7, 'vote_count' => 20]);
        $this->rate($user, $movies, 100, ['vote_avg' => 1, 'vote_count' => 4]);
        $contrarian = $this->rate($user, $movies, 20, ['vote_avg' => 9, 'vote_count' => 5]);

        $this->getJson('/api/profile/dna')
            ->assertOk()
            ->assertJsonPath('data.contrarian.item.id', $contrarian->id)
            ->assertJsonPath('data.contrarian.rating', 20);

        // Lo retirado mientras dura la caché deja de salir.
        $contrarian->update(['status' => Item::STATUS_INACTIVE]);
        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.contrarian', null);
    }

    public function test_el_adn_se_guarda_en_cache_y_se_renueva_al_votar_cambiar_y_borrar_un_voto(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 8, 80);
        $this->rate($user, $movies, 90, ['released_at' => '1994-05-01']);
        $item = $this->createItem($movies, ['released_at' => '1995-05-01']);
        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.missing', 1);

        // Sin eventos no se borra la caché: sigue el resultado guardado.
        $silent = Vote::withoutEvents(fn () => Vote::factory()->byUser($user)->forItem($this->createItem($movies))->rated(8)->create());
        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.missing', 1);
        Vote::withoutEvents(fn () => $silent->delete());

        $voteId = $this->postJson('/api/votes', ['item_id' => $item->id, 'type' => 'vote', 'rating' => 90])->assertCreated()->json('data.id');
        $response = $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.missing', 0);
        $this->assertEquals(90, $response->json('data.decade.average'));

        $this->putJson("/api/votes/{$voteId}", ['type' => 'vote', 'rating' => 100])->assertOk();
        $response = $this->getJson('/api/profile/dna')->assertOk();
        $this->assertEquals(95, $response->json('data.decade.average'));

        $this->deleteJson("/api/votes/{$voteId}")->assertSuccessful();
        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.missing', 1);
    }

    public function test_calcularlo_son_5_consultas_y_con_cache_4_sin_depender_de_los_titulos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $attrs = ['attributes' => ['genres' => ['Drama']], 'vote_avg' => 5, 'vote_count' => 9];
        // La primera petición con un título carga además los roles y los permisos.
        $this->rateMany($user, $movies, 10, 90, $attrs);
        $this->countQueries();

        foreach ([1, 20] as $more) {
            $this->rateMany($user, $movies, $more, 90, $attrs);

            $this->assertSame([5, 4], [$this->countQueries(), $this->countQueries()]);
        }
    }

    private function countQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/profile/dna')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_el_perfil_publico_solo_ensena_el_adn_si_su_dueno_lo_activa(): void
    {
        $user = User::factory()->create(['username' => 'ana_99']);
        $user->profile->update(['is_public' => true]);
        $this->rateMany($user, $this->createCategory(), 10, 90, ['attributes' => ['genres' => ['Drama']]]);

        $this->getJson('/api/users/ana_99')->assertOk()->assertJsonPath('data.dna', null);

        $user->profile->update(['show_dna' => true]);
        $this->getJson('/api/users/ana_99')
            ->assertOk()
            ->assertJsonPath('data.dna.rated', 10)
            ->assertJsonPath('data.dna.genres.0.name', 'Drama');

        // Con el perfil privado no lo ve nadie más; su dueño, sí, como el resto de la vista previa.
        $user->profile->update(['is_public' => false]);
        $this->getJson('/api/users/ana_99')->assertNotFound();
        $this->actingAsUser();
        $this->getJson('/api/users/ana_99')->assertNotFound();
        $this->actingAs($user)->getJson('/api/users/ana_99')->assertOk()->assertJsonPath('data.dna.rated', 10);
    }

    public function test_el_perfil_publico_no_dice_cuantos_titulos_faltan(): void
    {
        $user = User::factory()->create(['username' => 'ana_99']);
        $user->profile->update(['is_public' => true, 'show_dna' => true]);
        $this->rateMany($user, $this->createCategory(), 9, 90);

        $this->getJson('/api/users/ana_99')->assertOk()->assertJsonPath('data.dna', null);
    }

    public function test_mostrar_el_adn_viene_apagado_y_se_guarda_con_el_perfil(): void
    {
        $user = $this->actingAsUser();
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.show_dna', false);

        $this->putJson('/api/profile', ['show_dna' => true])->assertOk()->assertJsonPath('data.show_dna', true);

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'show_dna' => true]);
        $this->getJson('/api/profile/export')->assertOk()->assertJsonPath('data.profile.show_dna', true);
    }
}

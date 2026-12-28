<?php

namespace Tests\Feature\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CountsQueries;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\CreatesPeople;
use Tests\TestCase;

/**
 * ADN cultural: GET /api/profile/dna y su apartado del perfil público.
 */
class CulturalDnaTest extends TestCase
{
    use CountsQueries, CreatesItems, CreatesPeople, RefreshDatabase;

    private function rate(User $user, Category $category, int $rating, array $attrs = []): Item
    {
        $item = $this->createItem($category, ['released_at' => null, 'attributes' => [], ...$attrs]);
        Vote::factory()->byUser($user)->forItem($item)->rated($rating)->create();

        return $item;
    }

    private function rateMany(User $user, Category $category, int $count, int $rating, array $attrs = []): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->rate($user, $category, $rating, $attrs);
        }
    }

    public function test_con_menos_de_10_titulos_valorados_solo_dice_cuantos_faltan(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 8, 90, ['attributes' => ['genres' => ['Drama']], 'vote_avg' => 50, 'vote_count' => 9]);
        $this->rate($user, $movies, 90, ['status' => Item::STATUS_INACTIVE]);
        Vote::factory()->byUser($user)->forItem($this->createItem($movies))->want()->create();

        $this->getJson('/api/profile/dna')->assertOk()->assertExactJson(['data' => [
            'rated' => 8,
            'missing' => 2,
            'categories' => [],
            'genres' => [],
            'decade' => null,
            'community' => null,
            'contrarian' => null,
            'archetype' => null,
            'least_liked_genres' => [],
            'popularity' => null,
            'hidden_gem' => null,
            // El ADN de una categoría tiene su propio mínimo.
            'by_category' => [[
                'category' => ['id' => $movies->id, 'name' => 'Películas', 'slug' => 'peliculas', 'icon' => $movies->icon],
                'rated' => 8,
                'missing' => 0,
                'decade' => null,
                'favorites' => ['genres' => [['name' => 'Drama', 'titles' => 8, 'average' => 90]], 'directors' => [], 'cast' => []],
            ]],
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
        $this->rateMany($user, $this->createCategory('destinos', 'Destinos'), 10, 90, ['vote_avg' => 20, 'vote_count' => 4]);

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
        $this->rateMany($user, $movies, 5, 60, ['vote_avg' => 75, 'vote_count' => 5]);
        // Sin votos suficientes de la comunidad: no cuentan en ninguna de las dos medias.
        $this->rateMany($user, $movies, 5, 100, ['vote_avg' => 10, 'vote_count' => 4]);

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
            $this->rateMany($user, $movies, 10, $rating, ['vote_avg' => 80, 'vote_count' => 5]);

            $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.community.verdict', $verdict);
        }
    }

    public function test_la_opinion_a_contracorriente_es_la_mas_alejada_de_la_media_con_5_votos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 8, 80, ['vote_avg' => 70, 'vote_count' => 20]);
        $this->rate($user, $movies, 100, ['vote_avg' => 10, 'vote_count' => 4]);
        $contrarian = $this->rate($user, $movies, 20, ['vote_avg' => 90, 'vote_count' => 5]);

        $this->getJson('/api/profile/dna')
            ->assertOk()
            ->assertJsonPath('data.contrarian.item.id', $contrarian->id)
            ->assertJsonPath('data.contrarian.rating', 20);

        // Lo retirado mientras dura la caché deja de salir.
        $contrarian->update(['status' => Item::STATUS_INACTIVE]);
        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.contrarian', null);
    }

    public function test_los_generos_que_menos_gustan_van_del_peor_al_mejor_sin_los_que_gustan(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        // Reducidas: Bélica 60 − 30·8/13 = 41,5; Terror 60 − 60·2/7 = 42,9.
        $this->rateMany($user, $movies, 2, 0, ['attributes' => ['genres' => ['Terror']]]);
        $this->rateMany($user, $movies, 8, 30, ['attributes' => ['genres' => ['Bélica']]]);
        $this->rateMany($user, $movies, 2, 90, ['attributes' => ['genres' => ['Drama']]]);
        $this->rate($user, $movies, 0, ['attributes' => ['genres' => ['Western']]]);

        $response = $this->getJson('/api/profile/dna')->assertOk();

        $this->assertEquals([
            ['name' => 'Bélica', 'titles' => 8, 'average' => 30],
            ['name' => 'Terror', 'titles' => 2, 'average' => 0],
        ], $response->json('data.least_liked_genres'));
    }

    public function test_el_adn_de_una_categoria_solo_mira_sus_titulos_y_dice_cuantos_faltan(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory(attrs: ['sort_order' => 1]);
        $games = $this->createCategory('videojuegos', 'Videojuegos', ['sort_order' => 2]);
        $this->createCategory('destinos', 'Destinos', ['sort_order' => 3]);
        $this->createCategory('libros', 'Libros', ['sort_order' => 4]);
        $this->rateMany($user, $movies, 5, 80, ['released_at' => '1994-05-01', 'attributes' => ['genres' => ['Drama']]]);
        $this->rateMany($user, $games, 4, 100, ['released_at' => '2015-05-01', 'attributes' => ['genres' => ['Rol']]]);
        $this->rate($user, $games, 100, ['status' => Item::STATUS_INACTIVE]);

        $response = $this->getJson('/api/profile/dna')
            ->assertOk()
            ->assertJsonPath('data.by_category.*.category.slug', ['peliculas', 'videojuegos', 'destinos'])
            ->assertJsonPath('data.by_category.*.rated', [5, 4, 0])
            ->assertJsonPath('data.by_category.*.missing', [0, 1, 5])
            ->assertJsonPath('data.by_category.0.favorites.genres.*.name', ['Drama'])
            ->assertJsonPath('data.by_category.1.decade', null)
            ->assertJsonPath('data.by_category.1.favorites', ['genres' => [], 'platforms' => [], 'studios' => []]);

        $this->assertEquals(['year' => 1990, 'titles' => 5, 'average' => 80], $response->json('data.by_category.0.decade'));
    }

    public function test_videojuegos_tiene_plataformas_y_estudios_y_destinos_paises_y_regiones(): void
    {
        $user = $this->actingAsUser();
        $games = $this->createCategory('videojuegos', 'Videojuegos', ['sort_order' => 1]);
        $places = $this->createCategory('destinos', 'Destinos', ['sort_order' => 2]);
        $this->rateMany($user, $games, 5, 90, ['attributes' => ['genres' => ['Rol'], 'platforms' => ['PC', 'Switch'], 'developers' => ['FromSoftware']]]);
        $this->rate($user, $games, 100, ['attributes' => ['platforms' => ['Dreamcast'], 'developers' => ['Sega']]]);
        $this->rateMany($user, $places, 3, 90, ['attributes' => ['country' => 'Italia', 'region' => 'Véneto']]);
        $this->rateMany($user, $places, 2, 80, ['attributes' => ['country' => 'Japón', 'region' => null]]);

        $this->getJson('/api/profile/dna')
            ->assertOk()
            ->assertJsonPath('data.by_category.0.favorites.genres.*.name', ['Rol'])
            ->assertJsonPath('data.by_category.0.favorites.platforms.*.name', ['PC', 'Switch'])
            ->assertJsonPath('data.by_category.0.favorites.studios.*.name', ['FromSoftware'])
            ->assertJsonPath('data.by_category.1.favorites.countries.*.name', ['Italia', 'Japón'])
            ->assertJsonPath('data.by_category.1.favorites.regions.*.name', ['Véneto']);
    }

    public function test_las_personas_favoritas_salen_de_su_papel_con_dos_titulos_visibles_o_mas(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory(attrs: ['sort_order' => 1]);
        $series = $this->createCategory('series', 'Series', ['sort_order' => 2]);
        $films = collect([90, 80, 90, 40, 20])->map(fn (int $rating) => $this->rate($user, $movies, $rating));
        $shows = collect([100, 90, 50, 50, 50])->map(fn (int $rating) => $this->rate($user, $series, $rating));
        $hidden = $this->rate($user, $movies, 100, ['status' => Item::STATUS_INACTIVE]);

        $director = $this->createPerson(1);
        $this->addCredit($films[0], $director, 'director');
        $this->addCredit($films[1], $director, 'director');
        $this->createPerson(2, [$films[0], $films[2]]);
        $creator = $this->createPerson(3);
        $this->addCredit($shows[0], $creator, 'creator');
        $this->addCredit($shows[1], $creator, 'creator');
        // Ni un solo título, ni otro oculto, ni otro de otra categoría, ni un papel que no sale en la ficha, ni quien no gusta.
        $this->createPerson(4, [$films[0], $hidden, $shows[0]]);
        $uncredited = $this->createPerson(5, [$films[0]]);
        $this->addCredit($films[1], $uncredited, 'cast', null);
        $this->createPerson(6, [$films[3], $films[4]]);

        $response = $this->getJson('/api/profile/dna')->assertOk();

        $this->assertEquals([
            'genres' => [],
            'directors' => [['name' => 'Persona 1', 'titles' => 2, 'average' => 85]],
            'cast' => [['name' => 'Persona 2', 'titles' => 2, 'average' => 90]],
        ], $response->json('data.by_category.0.favorites'));
        $this->assertEquals([
            'genres' => [],
            'creators' => [['name' => 'Persona 3', 'titles' => 2, 'average' => 95]],
            'cast' => [],
        ], $response->json('data.by_category.1.favorites'));
    }

    public function test_dice_si_los_titulos_son_populares_o_minoritarios_para_su_categoria(): void
    {
        $movies = $this->createCategory();
        $games = $this->createCategory('videojuegos', 'Videojuegos');
        $places = $this->createCategory('destinos', 'Destinos');

        // Minoritarias de 10 con popularidad: 4 es el 40 %; 3, el 30 %; 1, el 10 %.
        foreach (['niche' => [4, 40], 'balanced' => [3, 30], 'mainstream' => [1, 10]] as $verdict => [$niche, $percentage]) {
            // La mediana de Películas queda en 100 y la de Videojuegos, en 1: cada escala se mira aparte.
            Item::query()->delete();
            collect([10, 100, 100, 200])->each(fn (int $popularity) => $this->createItem($movies, ['popularity' => $popularity]));
            $user = $this->actingAsUser();
            $this->rateMany($user, $movies, $niche, 70, ['popularity' => 99]);
            $this->rateMany($user, $movies, 8 - $niche, 70, ['popularity' => 100]);
            $this->rateMany($user, $games, 2, 70, ['popularity' => 1]);
            // Sin dato y con la población en su lugar: no cuentan.
            $this->rate($user, $movies, 70, ['popularity' => 0]);
            $this->rate($user, $places, 70, ['popularity' => 5]);

            $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.popularity', [
                'niche_percentage' => $percentage, 'titles' => 10, 'verdict' => $verdict,
            ]);
        }
    }

    public function test_con_menos_de_5_titulos_con_popularidad_no_dice_si_son_populares(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 4, 70, ['popularity' => 10]);
        $this->rateMany($user, $movies, 6, 70);

        $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.popularity', null);
    }

    public function test_la_joya_oculta_es_el_titulo_minoritario_mejor_valorado(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $this->rateMany($user, $movies, 10, 100, ['popularity' => 100]);
        // Sin dato de popularidad, retirada, o con una nota que no llega: no son joyas.
        $this->rate($user, $movies, 100);
        $this->rate($user, $movies, 100, ['popularity' => 1, 'status' => Item::STATUS_INACTIVE]);
        $this->rate($user, $movies, 79, ['popularity' => 1]);
        $url = '/api/profile/dna';
        $this->getJson($url)->assertOk()->assertJsonPath('data.hidden_gem', null);

        $this->rate($user, $movies, 80, ['popularity' => 2]);
        $this->rate($user, $movies, 90, ['popularity' => 50]);
        $gem = $this->rate($user, $movies, 90, ['popularity' => 20]);
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.hidden_gem.item.id', $gem->id)
            ->assertJsonPath('data.hidden_gem.rating', 90);
    }

    public function test_el_arquetipo_es_el_primero_que_cumple_sus_minimos(): void
    {
        $movies = $this->createCategory();
        $series = $this->createCategory('series', 'Series');
        $games = $this->createCategory('videojuegos', 'Videojuegos');
        $community = ['vote_avg' => 70, 'vote_count' => 5];
        // Cada caso: tandas de [categoría, títulos, nota, atributos].
        $cases = [
            'demanding' => [[$movies, 10, 60, $community]],
            // Cumple también el de los clásicos, que va después.
            'enthusiast' => [[$movies, 10, 80, ['released_at' => '1960-01-01', ...$community]]],
            'independent' => [[$movies, 5, 50, $community], [$movies, 5, 90, $community]],
            'classic' => [[$movies, 5, 70, ['released_at' => '1960-01-01']], [$movies, 5, 70]],
            'up_to_date' => [[$movies, 5, 70, ['released_at' => now()->toDateString()]], [$movies, 5, 70]],
            'versatile' => [[$movies, 6, 70], [$series, 2, 70], [$games, 2, 70]],
            'film' => [[$movies, 6, 70], [$series, 4, 70]],
            'series' => [[$movies, 4, 70], [$series, 6, 70]],
            'popular' => [[$movies, 5, 70, ['popularity' => 10]], [$series, 5, 70]],
            'balanced' => [[$movies, 5, 70], [$series, 5, 70]],
        ];

        foreach ($cases as $key => $batches) {
            $user = $this->actingAsUser();
            foreach ($batches as $batch) {
                [$category, $count, $rating] = $batch;
                $this->rateMany($user, $category, $count, $rating, $batch[3] ?? []);
            }

            // Los límites de popularidad guardados son de antes de crear estos títulos.
            Cache::forget('dna:niche_limits');
            $this->getJson('/api/profile/dna')->assertOk()->assertJsonPath('data.archetype.key', $key);
        }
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
        $other = $this->createItem($movies);
        $silent = Vote::withoutEvents(fn () => Vote::factory()->byUser($user)->forItem($other)->rated(80)->create());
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

    public function test_calcularlo_son_6_consultas_y_con_cache_4_sin_depender_de_los_titulos(): void
    {
        $user = $this->actingAsUser();
        $movies = $this->createCategory();
        $attrs = ['attributes' => ['genres' => ['Drama']], 'vote_avg' => 50, 'vote_count' => 9];
        $request = fn () => $this->getJson('/api/profile/dna')->assertOk();
        // La primera petición con un título carga además los roles, los permisos y los límites de popularidad.
        $this->rateMany($user, $movies, 10, 90, $attrs);
        $request();

        foreach ([1, 20] as $more) {
            $this->rateMany($user, $movies, $more, 90, $attrs);

            $this->assertSame([6, 4], [$this->countQueries($request), $this->countQueries($request)]);
        }
    }

    public function test_el_perfil_publico_solo_ensena_el_adn_si_su_dueno_lo_activa(): void
    {
        $user = User::factory()->publicProfile()->create(['username' => 'ana_99']);
        $this->rateMany($user, $this->createCategory(), 10, 90, ['attributes' => ['genres' => ['Drama']]]);

        $this->getJson('/api/users/ana_99')->assertOk()->assertJsonPath('data.dna', null);

        $user->profile->update(['show_dna' => true]);
        $this->getJson('/api/users/ana_99')
            ->assertOk()
            ->assertJsonPath('data.dna.rated', 10)
            ->assertJsonPath('data.dna.genres.0.name', 'Drama')
            // El resto del ADN solo lo ve su dueño, y en su página.
            ->assertJsonPath('data.dna', fn (array $dna) => array_keys($dna) === ['rated', 'missing', 'categories', 'genres', 'decade', 'community', 'contrarian']);

        // Con el perfil privado no lo ve nadie más; su dueño, sí, como el resto de la vista previa.
        $user->profile->update(['is_public' => false]);
        $this->getJson('/api/users/ana_99')->assertNotFound();
        $this->actingAsUser();
        $this->getJson('/api/users/ana_99')->assertNotFound();
        $this->actingAs($user)->getJson('/api/users/ana_99')->assertOk()->assertJsonPath('data.dna.rated', 10);
    }

    public function test_el_perfil_publico_no_dice_cuantos_titulos_faltan(): void
    {
        $user = User::factory()->publicProfile(['show_dna' => true])->create(['username' => 'ana_99']);
        $this->rateMany($user, $this->createCategory(), 9, 90);

        $this->getJson('/api/users/ana_99')->assertOk()->assertJsonPath('data.dna', null);
    }
}

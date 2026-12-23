<?php

namespace Tests\Feature\Soulmates;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\AffinityService;
use App\Services\Social\UserAffinityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * «Almas gemelas»: quién ve a quién en GET /api/soulmates y qué se enseña de cada persona.
 */
class SoulmatesTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private Category $peliculas;

    /** @var list<Item> */
    private array $items;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 12:00:00');
        $this->peliculas = $this->createCategory();
        $this->items = array_map(fn () => $this->createItem($this->peliculas), range(1, 5));
        $this->ana = $this->soulmate('ana');
        Sanctum::actingAs($this->ana);
    }

    public function test_solo_ve_a_otras_personas_quien_lo_ha_activado_y_solo_a_quienes_tambien(): void
    {
        $berto = $this->soulmate('berto');
        $this->soulmate('carla', ['soulmates_enabled' => false]);
        $this->recalculate();

        $this->assertSees(['berto']);

        // Desactivarlo surte efecto en la siguiente petición, para los dos
        Sanctum::actingAs($berto);
        $this->putJson('/api/profile', ['soulmates_enabled' => false])->assertOk()->assertJsonPath('data.soulmates_enabled', false);
        Sanctum::actingAs($berto->fresh());
        $this->getJson('/api/soulmates')->assertForbidden()->assertJsonPath('error.code', 'soulmates_disabled');
        Sanctum::actingAs($this->ana);
        $this->assertSees([]);
    }

    public function test_esta_apagado_por_defecto_y_exige_sesion(): void
    {
        $this->assertFalse(User::factory()->create()->profile->soulmates_enabled);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/soulmates')->assertUnauthorized();
        $this->postJson("/api/soulmates/{$this->ana->id}/dismiss")->assertUnauthorized();
    }

    /**
     * @return array<string, array{string, bool, bool}> Fecha de nacimiento, si la ve una adulta y si la ve alguien de 16.
     */
    public static function birthdates(): array
    {
        return [
            '13 años' => ['2013-06-01', false, false],
            'cumple 14 mañana' => ['2012-12-23', false, false],
            'cumple 14 hoy' => ['2012-12-22', false, true],
            '17 años' => ['2009-06-01', false, true],
            'cumple 18 mañana' => ['2008-12-23', false, true],
            'cumple 18 hoy' => ['2008-12-22', true, false],
        ];
    }

    #[DataProvider('birthdates')]
    public function test_menores_y_adultos_no_aparecen_entre_si(string $birthdate, bool $seenByAdult, bool $seenByMinor): void
    {
        $minor = $this->soulmate('menor', ['birthdate' => '2010-06-01']);
        $berto = $this->soulmate('berto', ['birthdate' => $birthdate]);
        $this->recalculate();

        $this->assertSame($seenByAdult, in_array('berto', $this->names($this->ana), true));
        $this->assertSame($seenByMinor, in_array('berto', $this->names($minor), true));

        // Y al revés: Berto solo ve a quien le ve
        $this->assertSame(array_keys(array_filter(['ana' => $seenByAdult, 'menor' => $seenByMinor])), $this->names($berto));
    }

    public function test_quien_nacio_un_29_de_febrero_cumple_18_el_1_de_marzo(): void
    {
        $this->soulmate('bisiesto', ['birthdate' => '2008-02-29']);
        $this->recalculate();

        $this->travelTo('2026-02-28 12:00:00');
        $this->assertSees([]);
        $this->travelTo('2026-03-01 12:00:00');
        $this->assertSees(['bisiesto']);
    }

    public function test_no_salen_personas_bloqueadas_baneadas_ni_descartadas_y_los_totales_no_lo_delatan(): void
    {
        config(['affinity.soulmates.per_page' => 2]);
        $people = array_map($this->soulmate(...), ['berto', 'carla', 'dani', 'eva', 'fede']);
        [$blocked, $blocker, $banned, $dismissed] = $people;
        $this->recalculate();
        $this->ana->blockedUsers()->attach($blocked);
        $blocker->blockedUsers()->attach($this->ana);
        $banned->forceFill(['is_banned' => true])->save();

        $this->postJson("/api/soulmates/{$dismissed->id}/dismiss")->assertOk();
        $this->postJson("/api/soulmates/{$dismissed->id}/dismiss")->assertOk();
        $this->recalculate();

        $this->assertSees(['fede'])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.last_page', 1);
        // Descartar es de una sola dirección: a la otra persona no se le nota
        $this->assertContains('ana', $this->names($dismissed));
    }

    public function test_descartar_responde_igual_aunque_la_persona_no_pueda_salir(): void
    {
        $enabled = $this->soulmate('berto');
        $disabled = $this->soulmate('carla', ['soulmates_enabled' => false]);
        $disabled->blockedUsers()->attach($this->ana);

        $this->assertSame(
            $this->postJson("/api/soulmates/{$enabled->id}/dismiss")->assertOk()->json(),
            $this->postJson("/api/soulmates/{$disabled->id}/dismiss")->assertOk()->json(),
        );
    }

    public function test_solo_ensena_los_datos_permitidos(): void
    {
        $berto = $this->soulmate('berto', ['biography' => 'Mi biografía secreta', 'city' => 'Cuenca']);
        $this->recalculate();

        $response = $this->assertSees(['berto']);

        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'username', 'avatar', 'biography', 'interested', 'percentage', 'categories', 'matches'],
            array_keys($response->json('data.0')),
        );
        $this->assertNull($response->json('data.0.username'));
        $this->assertNull($response->json('data.0.biography'));
        $this->assertCount(3, $response->json('data.0.matches'));
        $this->assertEqualsCanonicalizing(['id', 'name', 'category'], array_keys($response->json('data.0.matches.0')));
        foreach (['Mi biografía secreta', 'Cuenca', $berto->email, $berto->profile->birthdate->toDateString(), 'rating', 'score'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

        $berto->profile->update(['is_public' => true]);

        $this->getJson('/api/soulmates')
            ->assertJsonPath('data.0.username', 'berto')
            ->assertJsonPath('data.0.biography', 'Mi biografía secreta');
    }

    public function test_las_coincidencias_son_los_titulos_con_80_o_mas_de_los_dos(): void
    {
        $this->soulmate('berto', ratings: [79, 80, 100, 70, 60]);
        $this->recalculate();

        $this->assertSame(
            [$this->items[2]->id, $this->items[1]->id],
            $this->getJson('/api/soulmates')->json('data.0.matches.*.id'),
        );
    }

    public function test_los_porcentajes_son_los_de_la_comparacion_tambien_si_se_desactiva_un_titulo(): void
    {
        $series = $this->createCategory('series', 'Series');
        $shows = array_map(fn () => $this->createItem($series), range(1, 6));
        $berto = $this->soulmate('berto', ratings: [90, 85, 70, 95, 40]);
        foreach ($shows as $i => $show) {
            $this->rate($this->ana, $show, [90, 20, 80, 70, 95, 100][$i]);
            $this->rate($berto, $show, [70, 30, 90, 75, 85, 20][$i]);
        }
        $this->recalculate();

        $before = $this->assertMatchesComparison($berto);
        $shows[5]->update(['status' => Item::STATUS_INACTIVE]);
        $this->assertNotSame($before, $this->assertMatchesComparison($berto));
    }

    public function test_el_filtro_por_categoria_ordena_por_la_afinidad_en_ella(): void
    {
        $series = $this->createCategory('series', 'Series');
        $shows = array_map(fn () => $this->createItem($series), range(1, 5));
        $berto = $this->soulmate('berto', ratings: [90, 90, 90, 90, 90]);
        $carla = $this->soulmate('carla', ratings: [90, 90, 90, 90, 40]);
        $this->soulmate('dani');
        foreach ($shows as $i => $show) {
            $this->rate($this->ana, $show, 90);
            $this->rate($berto, $show, $i === 0 ? 40 : 90);
            $this->rate($carla, $show, 90);
        }
        $this->recalculate();

        $this->assertSame(['carla', 'berto'], $this->getJson('/api/soulmates?category=series')->assertOk()->json('data.*.name'));
        $this->assertSame('carla', $this->getJson('/api/soulmates?category=peliculas')->assertJsonCount(3, 'data')->json('data.2.name'));
        $this->getJson('/api/soulmates?category=no-existe')->assertUnprocessable();
    }

    public function test_dice_cuantos_votos_faltan_para_tener_personas_afines(): void
    {
        $this->getJson('/api/soulmates')->assertJsonPath('meta.missing_votes', 0);

        Sanctum::actingAs($this->soulmate('nueva', ratings: [90, 80]));
        $this->getJson('/api/soulmates')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.missing_votes', 3);
    }

    public function test_el_numero_de_consultas_no_depende_de_las_personas(): void
    {
        $this->soulmate('berto');
        $this->recalculate();
        $this->assertSees(['berto']);
        $few = $this->countQueries();

        array_map($this->soulmate(...), ['carla', 'dani', 'eva', 'fede', 'gala']);
        $this->recalculate();

        $this->assertSame($few, $this->countQueries());
        $this->getJson('/api/soulmates')->assertJsonCount(6, 'data');
    }

    /** Alguien que lo tiene activado y ha valorado los cinco títulos de la prueba. */
    private function soulmate(string $username, array $profile = [], array $ratings = [90, 90, 90, 90, 90]): User
    {
        $user = User::factory()->create();
        $user->forceFill(['username' => $username])->save();
        $user->profile->update(['birthdate' => '1990-05-10', 'soulmates_enabled' => true, ...$profile]);
        foreach ($ratings as $i => $rating) {
            $this->rate($user, $this->items[$i], $rating);
        }

        return $user;
    }

    private function rate(User $user, Item $item, int $rating): void
    {
        Vote::factory()->byUser($user)->forItem($item)->create(['rating' => $rating]);
    }

    private function recalculate(): void
    {
        app(UserAffinityService::class)->recalculate(User::query()->pluck('id')->all());
    }

    /** @return list<string> A quién ve; nadie si la API no le deja entrar. */
    private function names(User $viewer): array
    {
        Sanctum::actingAs($viewer);

        return $this->getJson('/api/soulmates')->json('data.*.name') ?? [];
    }

    private function assertSees(array $names): TestResponse
    {
        $response = $this->getJson('/api/soulmates')->assertOk();
        $this->assertEqualsCanonicalizing($names, $response->json('data.*.name'));

        return $response;
    }

    /** @return array<string, int> Porcentajes de la respuesta, por nombre de categoría y «total». */
    private function assertMatchesComparison(User $other): array
    {
        $expected = app(AffinityService::class)->between($this->ana, $other);
        $soulmate = $this->getJson('/api/soulmates')->assertOk()->json('data.0');

        $this->assertSame($expected['percentage'], $soulmate['percentage']);
        $this->assertEquals(
            array_filter(array_map(fn (array $affinity) => $affinity['percentage'], $expected['categories'])),
            array_column(array_map(fn (array $entry) => [$entry['category']['id'], $entry['percentage']], $soulmate['categories']), 1, 0),
        );

        return ['total' => $soulmate['percentage'], ...array_column($soulmate['categories'], 'percentage')];
    }

    private function countQueries(): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/soulmates')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}

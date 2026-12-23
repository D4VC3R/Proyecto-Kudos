<?php

namespace Tests\Feature\Affinity;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\AffinityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class AffinityServiceTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private User $ana;

    private User $luis;

    private Category $peliculas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->luis = User::factory()->create();
        $this->peliculas = $this->createCategory();
    }

    /**
     * @param  list<array{int, int}>  $ratings  Notas de Ana y de Luis para cada título en común.
     */
    #[DataProvider('handCalculatedCases')]
    public function test_el_porcentaje_coincide_con_el_calculado_a_mano(array $ratings, ?int $percentage, int $missing): void
    {
        $this->rateAll($ratings);

        $result = $this->compare();

        $this->assertSame($percentage, $result['percentage']);
        $this->assertSame(count($ratings), $result['common']);
        $this->assertSame($missing, $result['missing']);
    }

    public static function handCalculatedCases(): array
    {
        return [
            // s = 1 → 1 × 5/10 = 0,5 → 75
            'gustos iguales, justo 5 en común' => [array_fill(0, 5, [90, 90]), 75, 0],
            // s = 1 → 1 × 20/25 = 0,8 → 90
            'gustos iguales, 20 en común' => [array_fill(0, 20, [90, 90]), 90, 0],
            // s = −1 → −0,5 → 25
            'gustos opuestos' => [array_fill(0, 5, [100, 20]), 25, 0],
            // Σab = 1500, Σa² = 1800, Σb² = 1900 → s = 0,8111 → × 5/10 = 0,4056 → 70,28
            'gustos parecidos' => [[[90, 80], [80, 90], [70, 50], [40, 40], [60, 70]], 70, 0],
            'todo a 60 los dos' => [array_fill(0, 5, [60, 60]), 50, 0],
            'todo a 60 solo uno' => [array_fill(0, 5, [60, 95]), 50, 0],
            'justo 4 en común' => [array_fill(0, 4, [90, 90]), null, 1],
            'nada en común' => [[], null, 5],
        ];
    }

    public function test_es_simetrica(): void
    {
        $this->rateAll([[90, 80], [80, 90], [85, 85], [30, 95], [95, 30]]);

        $swap = fn (array $votes) => array_map(
            fn (array $vote) => ['item_id' => $vote['item_id'], 'rating_a' => $vote['rating_b'], 'rating_b' => $vote['rating_a']],
            $votes
        );
        $result = $this->compare();

        $this->assertCount(3, $result['matches']);
        $this->assertCount(2, $result['disagreements']);
        $this->assertSame(
            [...$result, 'matches' => $swap($result['matches']), 'disagreements' => $swap($result['disagreements'])],
            app(AffinityService::class)->between($this->luis, $this->ana)
        );
    }

    public function test_usa_la_nota_que_escribe_la_imagen_anterior(): void
    {
        $this->rateAll(array_fill(0, 5, [85, 85]));
        DB::table('votes')->update(['rating' => null]);

        $result = $this->compare();

        $this->assertSame(75, $result['percentage']);
        $this->assertSame(85, $result['matches'][0]['rating_a']);
    }

    public function test_cada_categoria_tiene_su_afinidad_y_su_minimo(): void
    {
        $series = $this->createCategory('series', 'Series');
        $this->rateAll(array_fill(0, 5, [100, 100]));
        $this->rateAll(array_fill(0, 4, [100, 20]), $series);
        $this->wantBoth(1);

        $result = $this->compare();

        // s = (5 − 4) / 9 = 0,1111 → × 9/14 = 0,0714 → 53,57, más 1 punto de la wishlist
        $this->assertSame(55, $result['percentage']);
        $this->assertEquals([
            $this->peliculas->id => ['percentage' => 75, 'common' => 5, 'missing' => 0],
            $series->id => ['percentage' => null, 'common' => 4, 'missing' => 1],
        ], $result['categories']);
    }

    public function test_la_wishlist_en_comun_suma_un_punto_por_titulo_hasta_cinco(): void
    {
        $this->rateAll(array_fill(0, 5, [90, 90]));

        $this->wantBoth(3);
        $this->assertSame(78, $this->compare()['percentage']);

        $this->wantBoth(4);
        $this->assertSame(80, $this->compare()['percentage']);
    }

    public function test_no_interesarle_el_mismo_titulo_a_los_dos_no_suma(): void
    {
        $this->rateAll(array_fill(0, 5, [90, 90]));
        $item = $this->createItem($this->peliculas);
        foreach ([$this->ana, $this->luis] as $user) {
            Vote::factory()->byUser($user)->forItem($item)->create(['type' => Vote::TYPE_NOT_INTERESTED, 'score' => null]);
        }

        $this->assertSame(75, $this->compare()['percentage']);
    }

    public function test_la_wishlist_no_pasa_el_total_de_100(): void
    {
        config(['affinity.shrinkage' => 0]);
        $this->rateAll(array_fill(0, 5, [90, 90]));
        $this->wantBoth(1);

        $this->assertSame(100, $this->compare()['percentage']);
    }

    public function test_la_wishlist_no_cuenta_para_el_minimo(): void
    {
        $this->rateAll(array_fill(0, 4, [90, 90]));
        $this->wantBoth(3);

        $result = $this->compare();

        $this->assertNull($result['percentage']);
        $this->assertSame(4, $result['common']);
        $this->assertSame(1, $result['missing']);
    }

    public function test_devuelve_las_coincidencias_y_los_desacuerdos_ordenados_y_con_limite(): void
    {
        config(['affinity.matches.limit' => 2, 'affinity.disagreements.limit' => 2]);
        [$match80, $match100, $match90, $almostMatch, $gap40, $gap90, $gap60, $gap39] = $this->rateAll([
            [80, 80], [100, 100], [85, 95], [79, 100], [30, 70], [95, 5], [20, 80], [50, 89],
        ]);

        $result = $this->compare();

        $this->assertSame([
            ['item_id' => $match100->id, 'rating_a' => 100, 'rating_b' => 100],
            ['item_id' => $match90->id, 'rating_a' => 85, 'rating_b' => 95],
        ], $result['matches']);
        $this->assertSame([
            ['item_id' => $gap90->id, 'rating_a' => 95, 'rating_b' => 5],
            ['item_id' => $gap60->id, 'rating_a' => 20, 'rating_b' => 80],
        ], $result['disagreements']);

        // Sin el límite entran también los que están justo en el umbral, y no los que se quedan a un punto
        config(['affinity.matches.limit' => 10, 'affinity.disagreements.limit' => 10]);
        $result = $this->compare();

        $this->assertSame([$match100->id, $match90->id, $match80->id], array_column($result['matches'], 'item_id'));
        $this->assertSame([$gap90->id, $gap60->id, $gap40->id], array_column($result['disagreements'], 'item_id'));
    }

    public function test_solo_cuentan_las_fichas_visibles_que_han_valorado_los_dos(): void
    {
        $inactiveCategory = $this->createCategory('libros', 'Libros');
        $inactiveCategory->update(['is_active' => false]);
        $this->rateAll([[90, 90]], $inactiveCategory);

        [$inactive, $deleted, $visible] = $this->rateAll([[90, 90], [90, 90], [90, 90]]);
        $inactive->update(['status' => Item::STATUS_INACTIVE]);
        $deleted->delete();

        $this->rate($this->ana, $this->createItem($this->peliculas), 90);
        $wantedByLuis = $this->createItem($this->peliculas);
        $this->rate($this->ana, $wantedByLuis, 90);
        $this->want($this->luis, $wantedByLuis);

        $result = $this->compare();

        $this->assertSame(1, $result['common']);
        $this->assertSame([$visible->id], array_column($result['matches'], 'item_id'));
    }

    public function test_compara_con_una_sola_consulta(): void
    {
        $this->rateAll(array_fill(0, 8, [90, 90]));
        $this->rateAll(array_fill(0, 8, [90, 20]), $this->createCategory('series', 'Series'));
        $this->wantBoth(3);

        DB::enableQueryLog();
        $this->compare();

        $this->assertCount(1, DB::getQueryLog());
    }

    private function compare(): array
    {
        return app(AffinityService::class)->between($this->ana, $this->luis);
    }

    /**
     * @param  list<array{int, int}>  $ratings  Notas de Ana y de Luis para cada título.
     * @return list<Item>
     */
    private function rateAll(array $ratings, ?Category $category = null): array
    {
        return array_map(function (array $pair) use ($category) {
            $item = $this->createItem($category ?? $this->peliculas);
            $this->rate($this->ana, $item, $pair[0]);
            $this->rate($this->luis, $item, $pair[1]);

            return $item;
        }, $ratings);
    }

    private function wantBoth(int $count): void
    {
        foreach (range(1, $count) as $ignored) {
            $item = $this->createItem($this->peliculas);
            $this->want($this->ana, $item);
            $this->want($this->luis, $item);
        }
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

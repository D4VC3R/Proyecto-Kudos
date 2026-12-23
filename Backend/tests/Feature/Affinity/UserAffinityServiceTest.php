<?php

namespace Tests\Feature\Affinity;

use App\Actions\Account\DeleteAccountAction;
use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\AffinityService;
use App\Services\Social\UserAffinityService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class UserAffinityServiceTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private Category $peliculas;

    /** @var list<Item> */
    private array $items;

    /** @var list<Item> */
    private array $wishlist = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->peliculas = $this->createCategory();
        $this->items = array_map(fn () => $this->createItem($this->peliculas), range(1, 5));
    }

    public function test_cada_pareja_tiene_el_mismo_resultado_que_en_affinity_service(): void
    {
        mt_srand(364);
        $inactive = $this->createItem($this->peliculas, ['status' => Item::STATUS_INACTIVE]);
        $items = [...$this->items, $inactive, ...array_map(fn () => $this->createItem($this->peliculas), range(1, 10))];
        $users = User::factory()->count(14)->create();
        // Notas parecidas a las de un gusto común, para que haya parejas a los dos lados de 50
        $tastes = array_map(fn () => mt_rand(20, 95), $items);

        foreach ($users as $user) {
            foreach ($items as $i => $item) {
                match (true) {
                    mt_rand(1, 10) <= 6 => $this->rate($user, $item, max(0, min(100, $tastes[$i] + mt_rand(-45, 45)))),
                    mt_rand(1, 2) === 1 => $this->want($user, $item),
                    default => null,
                };
            }
        }
        // Todo en el centro: 50 exacto, que solo pasa el mínimo si comparte títulos de la wishlist
        $neutral = User::factory()->create();
        foreach ($items as $i => $item) {
            $i < 8 ? $this->rate($neutral, $item, 60) : $this->want($neutral, $item);
        }
        $users->push($neutral);

        $this->recalculate(...$users);

        $expected = [];
        foreach ($users as $a) {
            foreach ($users->where('id', '!=', $a->id) as $b) {
                $affinity = app(AffinityService::class)->between($a, $b);
                if ($affinity['percentage'] > 50) {
                    $expected["{$a->id} {$b->id}"] = [$affinity['percentage'], $affinity['common']];
                }
            }
        }
        $stored = DB::table('user_affinities')->get()
            ->mapWithKeys(fn (object $row) => ["{$row->user_id} {$row->affine_user_id}" => [$row->percentage, $row->common]])
            ->all();

        $this->assertGreaterThan(50, count($expected));
        $this->assertLessThan(15 * 14, count($expected));
        $this->assertEquals($expected, $stored);
    }

    public function test_solo_guarda_parejas_con_cinco_titulos_en_comun_y_mas_de_50(): void
    {
        $ana = $this->fan();
        $fourInCommon = $this->fan(rating: 90, count: 4);
        $exactly50 = $this->fan(rating: 60);

        $this->recalculate($ana, $fourInCommon, $exactly50);
        $this->assertSame([], $this->affinesOf($ana));

        $this->rate($fourInCommon, $this->items[4], 90);
        $this->recalculate($fourInCommon);
        $this->assertSame([$fourInCommon->id => 75], $this->affinesOf($ana));
    }

    public function test_recalcular_a_uno_actualiza_las_dos_direcciones_y_no_toca_las_demas(): void
    {
        [$ana, $luis, $eva] = [$this->fan(), $this->fan(), $this->fan()];
        $this->travelTo('2026-12-20 02:00:00');
        $this->recalculate($ana, $luis, $eva);

        $item = $this->createItem($this->peliculas);
        $this->want($ana, $item);
        $this->want($luis, $item);
        $this->travelTo('2026-12-21 02:00:00');
        $this->recalculate($ana);

        $this->assertSame([$luis->id => 76, $eva->id => 75], $this->affinesOf($ana));
        $this->assertSame([$ana->id => 76, $eva->id => 75], $this->affinesOf($luis));
        $this->assertSame(
            ['2026-12-20 02:00:00', '2026-12-21 02:00:00'],
            DB::table('user_affinities')->where('user_id', $luis->id)->orderBy('calculated_at')->pluck('calculated_at')->all()
        );
    }

    public function test_solo_estan_pendientes_quienes_han_cambiado_sus_votos_o_su_wishlist(): void
    {
        [$rates, $changes, $deletes, $wants, $same] = $users = array_map(fn () => $this->fan(), range(1, 5));
        User::factory()->create();
        $this->assertEqualsCanonicalizing(array_column($users, 'id'), $this->outdated());

        $this->recalculate(...$users);
        $this->assertSame([], $this->outdated());

        $item = $this->createItem($this->peliculas);
        $this->rate($rates, $item, 80);
        Vote::query()->where('user_id', $changes->id)->first()->update(['rating' => 91]);
        Vote::query()->where('user_id', $deletes->id)->first()->delete();
        $this->want($wants, $item);
        Vote::factory()->byUser($same)->forItem($item)->create(['type' => Vote::TYPE_NOT_INTERESTED, 'score' => null]);

        $this->assertEqualsCanonicalizing([$rates->id, $changes->id, $deletes->id, $wants->id], $this->outdated());
    }

    public function test_guarda_solo_las_personas_mas_afines_hasta_el_limite(): void
    {
        config(['affinity.stored.limit' => 2]);
        $ana = $this->fan();
        $best = $this->fan(wanted: 2);
        $second = $this->fan(wanted: 1);
        $third = $this->fan();
        $this->want($ana, ...$this->wishlist);

        $this->recalculate($ana, $third);
        $this->assertCount(2, $this->affinesOf($ana));

        // Al calcular solo a los demás, entran en la lista de Ana y sale la última
        $this->recalculate($best, $second);
        $this->assertSame([$best->id => 77, $second->id => 76], $this->affinesOf($ana));
        $this->assertNotContains($ana->id, $this->outdated());

        // Si alguien baja de una lista llena, su sitio puede ser de quien no estaba guardado
        Vote::query()->where('user_id', $best->id)->where('type', Vote::TYPE_VOTE)->update(['score' => 0]);
        $this->recalculate($best);
        $this->assertSame([$second->id => 76], $this->affinesOf($ana));
        $this->assertContains($ana->id, $this->outdated());

        $this->recalculate($ana);
        $this->assertSame([$second->id => 76, $third->id => 75], $this->affinesOf($ana));
    }

    public function test_una_cuenta_baneada_desaparece_y_vuelve_al_vencer_la_suspension(): void
    {
        [$ana, $luis] = [$this->fan(), $this->fan()];
        $this->recalculate($ana, $luis);

        $this->actingAsAdmin();
        $this->patchJson("/api/admin/users/{$luis->id}/ban", ['days' => 7, 'reason' => 'Spam'])->assertOk();

        $this->assertDatabaseEmpty('user_affinities');
        $this->assertSame([], $this->outdated());

        $this->travel(8)->days();
        $this->assertSame([$luis->id], $this->outdated());
        $this->recalculate($luis);
        $this->assertSame([$luis->id => 75], $this->affinesOf($ana));
    }

    public function test_una_cuenta_borrada_desaparece_y_deja_pendientes_las_listas_en_las_que_salia(): void
    {
        [$ana, $luis, $eva] = [$this->fan(), $this->fan(), $this->fan()];
        $this->recalculate($ana, $luis, $eva);

        app(DeleteAccountAction::class)->execute($luis);

        $this->assertSame([$eva->id => 75], $this->affinesOf($ana));
        $this->assertSame(2, DB::table('user_affinities')->count());
        $this->assertEqualsCanonicalizing([$ana->id, $eva->id], $this->outdated());
    }

    public function test_un_fallo_a_medias_conserva_los_datos_anteriores(): void
    {
        [$ana, $luis] = [$this->fan(), $this->fan()];
        $this->recalculate($ana, $luis);
        $before = DB::table('user_affinities')->orderBy('user_id')->get();
        $this->want($ana, $this->createItem($this->peliculas));

        // Falla cuando las filas anteriores ya están borradas
        DB::beforeExecuting(function (string $query) {
            if (str_starts_with($query, 'insert into "user_affinities"')) {
                DB::statement('SELECT 1 / 0');
            }
        });

        try {
            $this->recalculate($ana);
            $this->fail('El cálculo tenía que fallar.');
        } catch (QueryException) {
            $this->assertEquals($before, DB::table('user_affinities')->orderBy('user_id')->get());
            $this->assertSame([$ana->id], $this->outdated());
        }
    }

    /**
     * Usuario con los primeros títulos valorados con la misma nota y, si se pide, parte de la wishlist común.
     */
    private function fan(int $rating = 90, int $count = 5, int $wanted = 0): User
    {
        $user = User::factory()->create();
        foreach (array_slice($this->items, 0, $count) as $item) {
            $this->rate($user, $item, $rating);
        }
        while (count($this->wishlist) < $wanted) {
            $this->wishlist[] = $this->createItem($this->peliculas);
        }
        $this->want($user, ...array_slice($this->wishlist, 0, $wanted));

        return $user;
    }

    private function recalculate(User ...$users): void
    {
        app(UserAffinityService::class)->recalculate(array_column($users, 'id'));
    }

    /**
     * @return list<string>
     */
    private function outdated(): array
    {
        return app(UserAffinityService::class)->outdatedUserIds()->all();
    }

    /**
     * @return array<string, int> Porcentaje por ID, de más a menos afín.
     */
    private function affinesOf(User $user): array
    {
        return DB::table('user_affinities')->where('user_id', $user->id)
            ->orderByDesc('percentage')->pluck('percentage', 'affine_user_id')->all();
    }

    private function rate(User $user, Item $item, int $rating): void
    {
        Vote::factory()->byUser($user)->forItem($item)->create(['rating' => $rating]);
    }

    private function want(User $user, Item ...$items): void
    {
        foreach ($items as $item) {
            Vote::factory()->byUser($user)->forItem($item)->create(['type' => Vote::TYPE_WANT, 'score' => null]);
        }
    }
}

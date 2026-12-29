<?php

namespace Tests\Feature\Site;

use App\Actions\Lists\CreateUserListAction;
use App\Catalog\PersonSynchronizer;
use App\Models\Item;
use App\Models\Person;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Dos altas simultáneas con el mismo nombre, en los tres modelos de HasUniqueSlug.
 */
class UniqueSlugRaceTest extends TestCase
{
    use RefreshDatabase;

    /** Veces que se han consultado los slugs ocupados. */
    private int $lookups = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // La otra petición: una conexión aparte, que confirma sus datos fuera de la transacción del test.
        config(['database.connections.rival' => config('database.connections.pgsql')]);
    }

    protected function tearDown(): void
    {
        // RefreshDatabase no deshace lo que ha confirmado la otra conexión.
        foreach (['lists', 'items', 'people', 'categories', 'users'] as $table) {
            DB::connection('rival')->table($table)->delete();
        }
        DB::purge('rival');

        parent::tearDown();
    }

    /** Ejecuta $rival justo después de la primera consulta de slugs ocupados, antes de guardar. */
    private function afterFirstLookup(?Closure $rival = null): void
    {
        DB::listen(function (QueryExecuted $query) use ($rival) {
            if ($query->connectionName !== 'rival' && str_contains($query->sql, '"slug"::text like')) {
                if (++$this->lookups === 1 && $rival) {
                    DB::usingConnection('rival', $rival);
                }
            }
        });
    }

    /** @return array<string, array{Closure(): Model}> */
    public static function creations(): array
    {
        return [
            'lista' => [fn () => app(CreateUserListAction::class)->execute(User::factory()->create(), ['title' => 'Mismo nombre'])],
            'ítem' => [fn () => Item::factory()->create(['name' => 'Mismo nombre'])],
            'persona' => [function () {
                $person = Person::query()->create([
                    'name' => 'Mismo nombre',
                    'last_synced_at' => now(),
                ]);
                $person->sources()->create(['provider' => 'tmdb', 'external_id' => fake()->unique()->randomNumber()]);
                app(PersonSynchronizer::class)->sync($person);

                return $person;
            }],
        ];
    }

    #[DataProvider('creations')]
    public function test_si_otra_peticion_se_queda_con_el_slug_se_guarda_con_el_siguiente(Closure $create): void
    {
        Http::fake(['api.themoviedb.org/*' => Http::response(['name' => 'Mismo nombre', 'biography' => 'Biografía.'])]);
        $rival = null;
        $this->afterFirstLookup(function () use ($create, &$rival) {
            $rival = $create();
        });

        $created = $create();

        $this->assertSame('mismo-nombre', $rival->fresh()->slug);
        $this->assertSame('mismo-nombre-2', $created->fresh()->slug);
    }

    public function test_el_choque_con_otro_indice_unico_no_se_reintenta(): void
    {
        Item::factory()->create(['wikidata_id' => 'Q1']);
        $this->afterFirstLookup();

        try {
            Item::factory()->create(['wikidata_id' => 'Q1']);
            $this->fail('El QID repetido tenía que fallar.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertSame(['wikidata_id'], $e->columns);
        }

        $this->assertSame(1, $this->lookups);
    }
}

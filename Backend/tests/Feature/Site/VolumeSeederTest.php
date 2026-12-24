<?php

namespace Tests\Feature\Site;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Items\ItemStatsService;
use Database\Seeders\VolumeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class VolumeSeederTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    /** Volumen reducido: el mismo proceso que el de por defecto, en una fracción del tiempo. */
    private const VOLUME = [
        'items' => ['peliculas' => 40, 'series' => 30],
        'users' => 20,
        'votes_per_user' => 8,
        'comments' => 15,
        'lists' => 4,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake();
        $this->app->instance(VolumeSeeder::class, new VolumeSeeder(self::VOLUME));
    }

    /** Pasa la aplicación al entorno local: VolumeSeeder solo se ejecuta ahí. */
    private function actAsLocal(): void
    {
        $this->app['env'] = 'local';
    }

    /** Dos películas y tres series reales (con imágenes y atributos). */
    private function createCatalog(): void
    {
        $movies = $this->createCategory('peliculas', 'Películas');
        $series = $this->createCategory('series', 'Series');

        foreach (['Origen', 'Alien'] as $name) {
            $this->createItem($movies, ['name' => $name, 'slug' => Str::slug($name), 'attributes' => ['genres' => ['Ciencia ficción']]]);
        }
        foreach (['Lost', 'Dark', 'Fargo'] as $name) {
            $this->createItem($series, ['name' => $name, 'slug' => Str::slug($name), 'attributes' => ['genres' => ['Drama']]]);
        }
    }

    private function syntheticUsers()
    {
        return User::query()->where('email', 'like', VolumeSeeder::EMAIL_PATTERN);
    }

    public function test_se_niega_a_ejecutarse_fuera_de_local(): void
    {
        $this->createCatalog();

        try {
            app(VolumeSeeder::class)->run();
            $this->fail('VolumeSeeder no debería ejecutarse fuera de local.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('solo se ejecuta en local', $e->getMessage());
        }

        $this->assertSame(5, Item::query()->count());
        $this->assertSame(0, $this->syntheticUsers()->count());
    }

    public function test_se_niega_a_ampliar_la_base_de_desarrollo(): void
    {
        $this->createCatalog();
        $this->actAsLocal();
        $connection = DB::connection();
        $original = $connection->getDatabaseName();
        // Solo cambia el nombre que ve el seeder: la conexión sigue abierta contra testing.
        $connection->setDatabaseName('kudos_db');

        try {
            app(VolumeSeeder::class)->run();
            $this->fail('VolumeSeeder no debería ampliar kudos_db.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no amplía kudos_db', $e->getMessage());
        } finally {
            $connection->setDatabaseName($original);
        }

        $this->assertSame(5, Item::query()->count());
        $this->assertSame(0, $this->syntheticUsers()->count());
        $this->assertSame(0, Vote::query()->count());
    }

    public function test_clona_los_items_hasta_el_total_de_cada_categoria(): void
    {
        $this->createCatalog();
        $this->actAsLocal();

        $this->seed(VolumeSeeder::class);

        $this->assertSame(40, Item::query()->whereHas('category', fn ($q) => $q->where('slug', 'peliculas'))->count());
        $this->assertSame(30, Item::query()->whereHas('category', fn ($q) => $q->where('slug', 'series'))->count());

        // Cada clon conserva las imágenes, los atributos y la descripción de su original, con un slug propio.
        $original = Item::query()->where('slug', 'origen')->firstOrFail();
        $clones = Item::query()->where('slug', 'like', 'origen-p%')->get();
        $this->assertNotEmpty($clones);
        foreach ($clones as $clone) {
            $this->assertStringStartsWith('Origen ', $clone->name);
            $this->assertEquals($original->images, $clone->images);
            $this->assertEquals($original->attributes, $clone->attributes);
            $this->assertSame($original->description, $clone->description);
            $this->assertNull($clone->wikidata_id);
            $this->assertLessThanOrEqual(500, $clone->popularity);
        }
        $this->assertSame(70, Item::query()->distinct()->count('slug'));

        Http::assertNothingSent();
    }

    public function test_crea_usuarios_votos_y_kudos_coherentes(): void
    {
        $this->createCatalog();
        $this->actAsLocal();

        $this->seed(VolumeSeeder::class);

        $this->assertSame(20, $this->syntheticUsers()->count());
        $this->assertSame(20, $this->syntheticUsers()->has('profile')->count());

        // Las elecciones repetidas se descartan: como mucho votes_per_user por usuario.
        $votes = Vote::query()->whereIn('user_id', $this->syntheticUsers()->select('id'))->get();
        $this->assertGreaterThan(0, $votes->count());
        $this->assertLessThanOrEqual(20 * 8, $votes->count());
        foreach ($votes as $vote) {
            if ($vote->type === Vote::TYPE_VOTE) {
                $this->assertTrue($vote->rating >= 0 && $vote->rating <= 100);
            } else {
                $this->assertContains($vote->type, [Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED]);
                $this->assertNull($vote->rating);
            }
        }

        // Un movimiento de kudos por voto con nota, y el total de cada usuario cuadra con su libro.
        $rated = $votes->where('type', Vote::TYPE_VOTE)->count();
        $this->assertSame($rated, DB::table('kudos_transactions')->where('reason', 'vote_first_time_item')->count());
        $this->assertSame([(int) config('kudos.voting.reward')], DB::table('kudos_transactions')->distinct()->pluck('kudos_amount')->map(fn ($v) => (int) $v)->all());
        $this->artisan('kudos:audit-consistency')
            ->expectsOutputToContain('Desajustes detectados: 0')
            ->assertSuccessful();

        // Estadísticas de cada ítem como las deja ItemStatsService.
        $service = app(ItemStatsService::class);
        foreach (Item::query()->get() as $item) {
            $itemVotes = Vote::query()->where('item_id', $item->id)->where('type', Vote::TYPE_VOTE);
            $this->assertSame($itemVotes->count(), $item->vote_count);
            $avg = $item->vote_count > 0 ? round((float) $itemVotes->avg('rating'), 1) : 0.0;
            $this->assertEqualsWithDelta($avg, $item->vote_avg, 0.0001);
            $this->assertEqualsWithDelta(
                $service->bayesScore($item->vote_count, $item->vote_avg, $service->categoryMean($item->category_id)),
                $item->bayes_score,
                0.001
            );
        }

        // Ningún voto sobre ítems inactivos: la cola de popularidad solo tiene activos.
        $this->assertSame(0, Vote::query()->whereIn('item_id', Item::query()->where('status', Item::STATUS_INACTIVE)->select('id'))->count());
    }

    public function test_crea_comentarios_y_listas_coherentes(): void
    {
        $this->createCatalog();
        $this->actAsLocal();

        $this->seed(VolumeSeeder::class);

        $comments = DB::table('item_comments')->get();
        $this->assertCount(15, $comments);
        $syntheticIds = $this->syntheticUsers()->pluck('id')->all();
        foreach ($comments as $comment) {
            $this->assertContains($comment->user_id, $syntheticIds);
            $this->assertGreaterThan(0, Item::query()->findOrFail($comment->item_id)->vote_count);
        }

        $lists = DB::table('lists')->get();
        $this->assertCount(4, $lists);
        $this->assertSame(4, $lists->pluck('user_id')->unique()->count());
        foreach ($lists as $list) {
            $positions = DB::table('list_items')->where('list_id', $list->id)->orderBy('position')->pluck('position')->all();
            $this->assertNotEmpty($positions);
            $this->assertLessThanOrEqual(30, count($positions));
            $this->assertSame(range(1, count($positions)), $positions);
            $this->assertSame(count($positions), (int) $list->items_count);
            $this->assertSame(
                DB::table('list_items')->where('list_id', $list->id)->where('position', 1)->value('item_id'),
                $list->cover_item_id
            );
        }
    }

    public function test_no_amplia_dos_veces_la_misma_base(): void
    {
        $this->createCatalog();
        $this->actAsLocal();
        $this->seed(VolumeSeeder::class);
        $counts = [Item::query()->count(), User::query()->count(), Vote::query()->count(), DB::table('lists')->count()];

        $this->artisan('db:seed', ['--class' => VolumeSeeder::class])
            ->expectsOutputToContain('ya está ampliada')
            ->assertSuccessful();

        $this->assertSame($counts, [Item::query()->count(), User::query()->count(), Vote::query()->count(), DB::table('lists')->count()]);
    }

    public function test_sin_items_no_crea_nada(): void
    {
        $this->createCategory('peliculas', 'Películas');
        $this->actAsLocal();

        $this->artisan('db:seed', ['--class' => VolumeSeeder::class])
            ->expectsOutputToContain('No hay ítems que clonar')
            ->assertSuccessful();

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Vote::query()->count());
    }
}

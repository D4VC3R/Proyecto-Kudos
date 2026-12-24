<?php

namespace Tests\Feature\Items;

use App\Jobs\RecalculateItemQualityJob;
use App\Jobs\RecalculateItemStatsJob;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * items:recalculate-quality e items:recalculate-stats: mismas opciones y mismo reparto en jobs.
 */
class RecalculateItemsCommandsTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public static function commands(): array
    {
        return [
            'calidad' => ['items:recalculate-quality', RecalculateItemQualityJob::class],
            'estadísticas' => ['items:recalculate-stats', RecalculateItemStatsJob::class],
        ];
    }

    #[DataProvider('commands')]
    public function test_el_comando_encola_un_job_por_bloque_en_la_cola_catalog(string $command, string $job): void
    {
        Queue::fake();
        $category = $this->createCategory();
        $ids = array_map(fn () => $this->createItem($category)->id, range(1, 3));

        $this->artisan($command, ['--chunk' => 2])->assertSuccessful();

        Queue::assertPushedOn('catalog', $job);
        Queue::assertPushed($job, 2);
        $this->assertEqualsCanonicalizing($ids, Queue::pushed($job)->flatMap(fn ($pushed) => $pushed->itemIds)->all());
    }

    #[DataProvider('commands')]
    public function test_el_comando_filtra_por_categoria(string $command, string $job): void
    {
        Queue::fake();
        $this->createItem($this->createCategory());
        $serie = $this->createItem($this->createCategory('series', 'Series'));

        $this->artisan($command, ['--category' => 'series'])->assertSuccessful();

        $this->assertSame([$serie->id], Queue::pushed($job)->sole()->itemIds);
    }

    #[TestWith(['items:recalculate-quality'])]
    #[TestWith(['items:recalculate-stats'])]
    public function test_el_comando_falla_si_la_categoria_no_existe(string $command): void
    {
        Queue::fake();

        $this->artisan($command, ['--category' => 'no-existe'])->assertFailed();

        Queue::assertNothingPushed();
    }

    #[TestWith(['items:recalculate-quality', '30 3 * * 1'])]
    #[TestWith(['items:recalculate-stats', '0 3 * * *'])]
    public function test_el_comando_esta_programado(string $command, string $cron): void
    {
        // schedule:list carga routes/console.php, donde se registra la programación.
        Artisan::call('schedule:list');

        $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, $command));

        $this->assertSame($cron, $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_el_comando_calcula_la_calidad_de_items_sembrados_sin_eventos(): void
    {
        // Sin Queue::fake(): la cola es 'sync' en los tests y el job se ejecuta al encolarse.
        $category = $this->createCategory();
        $good = $this->createItem($category, ['name' => 'Ficha completa']);
        $poor = $this->createItem($category, ['name' => 'Ficha pobre', 'images' => [], 'description' => 'Item importado.']);

        // Simula el sembrado: ítems creados sin eventos, con quality_score = 0.
        DB::table('items')->update(['quality_score' => 0]);

        $this->artisan('items:recalculate-quality')->assertSuccessful();

        $this->assertSame(80, $good->fresh()->quality_score);
        $this->assertSame(0, $poor->fresh()->quality_score);
    }

    public function test_el_recalculo_de_calidad_no_toca_updated_at(): void
    {
        $item = $this->createItem($this->createCategory());
        $updatedAt = $item->fresh()->updated_at;
        DB::table('items')->where('id', $item->id)->update(['quality_score' => 0]);

        $this->travel(1)->days();
        $this->artisan('items:recalculate-quality')->assertSuccessful();

        $fresh = $item->fresh();
        $this->assertEquals($updatedAt, $fresh->updated_at);
        $this->assertSame(80, $fresh->quality_score);
    }

    public function test_el_comando_corrige_las_estadisticas_desfasadas(): void
    {
        // Sin Queue::fake(): la cola es 'sync' en los tests y el job se ejecuta al encolarse.
        $category = $this->createCategory();
        $item1 = $this->createItem($category, ['vote_avg' => 3, 'vote_count' => 10]);
        $item2 = $this->createItem($category, ['vote_avg' => 6, 'vote_count' => 4]);

        [$u1, $u2, $u3] = User::factory()->count(3)->create()->all();
        Vote::factory()->byUser($u1)->forItem($item1)->rated(7.5)->create();
        Vote::factory()->byUser($u2)->forItem($item1)->rated(8.0)->create();
        Vote::factory()->byUser($u3)->forItem($item1)->unrated(Vote::TYPE_SKIP)->create();

        $this->artisan('items:recalculate-stats')->assertSuccessful();

        $item1 = $item1->fresh();
        $this->assertEquals(7.75, (float) $item1->vote_avg);
        $this->assertSame(2, (int) $item1->vote_count);

        $item2 = $item2->fresh();
        $this->assertEquals(0, (float) $item2->vote_avg);
        $this->assertSame(0, (int) $item2->vote_count);
    }
}

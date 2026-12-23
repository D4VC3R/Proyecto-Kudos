<?php

namespace Tests\Feature\Affinity;

use App\Jobs\ImportVotesJob;
use App\Jobs\RecalculateUserAffinitiesJob;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Services\Social\UserAffinityService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Cuándo se encola el cálculo de las personas afines: cada noche, al llegar al mínimo de votos y al importar.
 */
class RecalculateUserAffinitiesTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    public function test_el_comando_encola_en_catalog_a_los_pendientes_por_bloques(): void
    {
        $item = $this->createItem($this->createCategory());
        $users = User::factory()->count(102)->create();
        $users->each(fn (User $user) => Vote::factory()->byUser($user)->forItem($item)->create(['rating' => 80]));
        app(UserAffinityService::class)->recalculate([$users->first()->id]);
        Queue::fake();

        $this->artisan('affinities:recalculate')->assertSuccessful();

        Queue::assertPushedOn('catalog', RecalculateUserAffinitiesJob::class);
        $jobs = Queue::pushed(RecalculateUserAffinitiesJob::class);
        $this->assertSame([100, 1], $jobs->map(fn ($job) => count($job->userIds))->all());
        $this->assertEqualsCanonicalizing($users->skip(1)->pluck('id')->all(), $jobs->flatMap->userIds->all());

        $this->artisan('affinities:recalculate', ['--all' => true])
            ->expectsOutputToContain('Encolados 2 jobs con '.User::query()->count().' usuarios')
            ->assertSuccessful();
    }

    public function test_esta_programado_cada_noche_a_una_hora_libre(): void
    {
        // schedule:list carga routes/console.php, donde se registra la programación.
        Artisan::call('schedule:list');
        $atTwo = collect(app(Schedule::class)->events())->where('expression', '0 2 * * *')->values();

        $this->assertCount(1, $atTwo);
        $this->assertStringContainsString('affinities:recalculate', $atTwo[0]->command);
        $this->assertTrue($atTwo[0]->withoutOverlapping);
    }

    public function test_el_quinto_titulo_valorado_encola_el_calculo(): void
    {
        Queue::fake([RecalculateUserAffinitiesJob::class]);
        $category = $this->createCategory();
        Sanctum::actingAs($user = User::factory()->create());

        foreach (range(1, 3) as $ignored) {
            $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => 80])->assertCreated();
        }
        $wanted = $this->createItem($category);
        $this->postJson('/api/votes', ['item_id' => $wanted->id, 'type' => 'want'])->assertCreated();
        $this->postJson('/api/votes', ['item_id' => $this->createItem($category)->id, 'type' => 'vote', 'rating' => 80])->assertCreated();
        Queue::assertNothingPushed();

        // También cuenta valorar algo que estaba en la wishlist
        $vote = Vote::query()->where('item_id', $wanted->id)->first();
        $this->putJson("/api/votes/{$vote->id}", ['type' => 'vote', 'rating' => 80])->assertOk();

        Queue::assertPushed(RecalculateUserAffinitiesJob::class, fn ($job) => $job->userIds === [$user->id]);
    }

    public function test_terminar_una_importacion_encola_el_calculo(): void
    {
        Queue::fake([RecalculateUserAffinitiesJob::class]);
        $import = VoteImport::query()->create([
            'user_id' => User::factory()->create()->id,
            'source' => VoteImport::SOURCE_TMDB,
            'status' => VoteImport::STATUS_IMPORTING,
            'scale' => 10,
            'max_rating' => 10,
            'summary' => [],
        ]);

        ImportVotesJob::dispatchSync($import->id);

        Queue::assertPushed(RecalculateUserAffinitiesJob::class, fn ($job) => $job->userIds === [$import->user_id]);
    }

    public function test_un_usuario_se_encola_como_mucho_una_vez_por_hora(): void
    {
        $this->freezeSecond();
        Queue::fake();
        $affinities = app(UserAffinityService::class);
        $userId = User::factory()->create()->id;
        $delays = fn () => Queue::pushed(RecalculateUserAffinitiesJob::class)->map(fn ($job) => $job->delay->toDateTimeString())->all();
        $first = now()->toDateTimeString();
        $second = now()->addHour()->toDateTimeString();

        $affinities->queue($userId);
        $this->travel(10)->minutes();
        // Dentro de la misma hora se deja uno para cuando se cumpla, y solo uno
        $affinities->queue($userId);
        $affinities->queue($userId);
        $this->assertSame([$first, $second], $delays());

        $this->travel(3)->hours();
        $affinities->queue($userId);
        $this->assertSame([$first, $second, now()->toDateTimeString()], $delays());
    }
}

<?php

namespace Tests\Feature\Notifications;

use App\Console\Commands\NotifyWishlistReleasesCommand;
use App\Models\User;
use App\Models\Vote;
use App\Notifications\ContentRemovedNotification;
use App\Notifications\WishlistReleasedNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

class PruneNotificationsTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    private const NOW = '2026-12-18 02:40:00';

    /**
     * Crea la notificación como si se hubiera enviado hace $daysAgo días (y leído al momento si $read).
     */
    private function notifyDaysAgo(User $user, Notification $notification, int $daysAgo, bool $read): string
    {
        $existing = $user->notifications()->pluck('id');
        $this->travelTo(Carbon::parse(self::NOW)->subDays($daysAgo));
        $user->notify($notification);
        $stored = $user->notifications()->whereNotIn('id', $existing)->sole();
        if ($read) {
            $stored->markAsRead();
        }
        $this->travelBack();

        return $stored->id;
    }

    private function contentRemoved(): ContentRemovedNotification
    {
        return new ContentRemovedNotification('comment', 'Texto del comentario', ContentRemovedNotification::ACTION_HIDDEN, 'Spam');
    }

    private function prune(): void
    {
        $this->travelTo(Carbon::parse(self::NOW));
        $this->artisan('notifications:prune')->assertSuccessful();
    }

    /**
     * @param  array<int, string>  $ids
     */
    private function assertKept(array $ids): void
    {
        foreach ($ids as $id) {
            $this->assertDatabaseHas('notifications', ['id' => $id]);
        }
    }

    /**
     * @param  array<int, string>  $ids
     */
    private function assertPruned(array $ids): void
    {
        foreach ($ids as $id) {
            $this->assertDatabaseMissing('notifications', ['id' => $id]);
        }
    }

    public function test_borra_las_leidas_a_los_90_dias_y_las_no_leidas_a_los_180(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem($this->createCategory(), ['released_at' => '2026-01-01']);
        $notification = fn () => new WishlistReleasedNotification($item);

        $kept = [
            $this->notifyDaysAgo($user, $notification(), 89, true),
            $this->notifyDaysAgo($user, $notification(), 91, false),
            $this->notifyDaysAgo($user, $notification(), 179, false),
        ];
        $pruned = [
            $this->notifyDaysAgo($user, $notification(), 91, true),
            $this->notifyDaysAgo($user, $notification(), 181, false),
            $this->notifyDaysAgo($user, $notification(), 181, true),
        ];

        $this->prune();

        $this->assertKept($kept);
        $this->assertPruned($pruned);
    }

    public function test_los_avisos_de_contenido_retirado_se_conservan_12_meses_leidos_o_no(): void
    {
        $user = User::factory()->create();

        $kept = [
            $this->notifyDaysAgo($user, $this->contentRemoved(), 200, true),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 364, false),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 364, true),
        ];
        $pruned = [
            $this->notifyDaysAgo($user, $this->contentRemoved(), 366, false),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 366, true),
        ];

        $this->prune();

        $this->assertKept($kept);
        $this->assertPruned($pruned);
    }

    public function test_los_plazos_se_leen_de_la_configuracion(): void
    {
        config([
            'kudos.notifications.read_retention_days' => 30,
            'kudos.notifications.unread_retention_days' => 60,
            'kudos.notifications.content_removed_retention_days' => 100,
        ]);
        $user = User::factory()->create();
        $item = $this->createItem($this->createCategory(), ['released_at' => '2026-01-01']);

        $kept = [
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 29, true),
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 59, false),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 99, true),
        ];
        $pruned = [
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 31, true),
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 61, false),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 101, true),
        ];

        $this->prune();

        $this->assertKept($kept);
        $this->assertPruned($pruned);
    }

    public function test_ningun_plazo_baja_de_la_ventana_de_la_wishlist(): void
    {
        config([
            'kudos.wishlist.release_lookback_days' => 7,
            'kudos.notifications.read_retention_days' => 1,
            'kudos.notifications.unread_retention_days' => 0,
            'kudos.notifications.content_removed_retention_days' => 2,
        ]);
        $user = User::factory()->create();
        $item = $this->createItem($this->createCategory(), ['released_at' => '2026-01-01']);

        $kept = [
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 6, true),
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 6, false),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 6, true),
        ];
        $pruned = [
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 8, true),
            $this->notifyDaysAgo($user, new WishlistReleasedNotification($item), 8, false),
            $this->notifyDaysAgo($user, $this->contentRemoved(), 8, true),
        ];

        $this->prune();

        $this->assertKept($kept);
        $this->assertPruned($pruned);
    }

    public function test_la_wishlist_no_repite_el_aviso_tras_purgar(): void
    {
        // Un plazo mal configurado por debajo de la ventana no debe borrar el aviso que la wishlist necesita.
        config(['kudos.notifications.read_retention_days' => 1]);
        $user = User::factory()->create();
        $item = $this->createItem($this->createCategory(), ['released_at' => '2026-12-12']);
        Vote::factory()->byUser($user)->forItem($item)->create(['type' => Vote::TYPE_WANT, 'score' => null]);

        $this->travelTo(Carbon::parse('2026-12-12 06:00:00'));
        $this->artisan('wishlist:notify-releases')->assertSuccessful();
        $notice = $user->unreadNotifications()->sole();
        $notice->markAsRead();

        // Seis días después la purga pasa y se pierde la marca de la caché: el comando vuelve a revisar
        // los últimos 7 días, que incluyen el estreno.
        $this->prune();
        Cache::forget(NotifyWishlistReleasesCommand::CACHE_KEY);
        $this->travelTo(Carbon::parse('2026-12-18 06:00:00'));
        $this->artisan('wishlist:notify-releases')->assertSuccessful();

        // El aviso original sigue ahí y no hay otro: si la purga lo hubiera borrado, se habría vuelto a enviar.
        $this->assertKept([$notice->id]);
        $this->assertSame(1, $user->notifications()->where('type', WishlistReleasedNotification::class)->count());
    }

    public function test_no_toca_las_notificaciones_de_otros_usuarios_dentro_de_plazo(): void
    {
        $old = User::factory()->create();
        $recent = User::factory()->create();
        $item = $this->createItem($this->createCategory(), ['released_at' => '2026-01-01']);

        $pruned = $this->notifyDaysAgo($old, new WishlistReleasedNotification($item), 200, false);
        $kept = $this->notifyDaysAgo($recent, new WishlistReleasedNotification($item), 10, true);

        $this->prune();

        $this->assertPruned([$pruned]);
        $this->assertKept([$kept]);
    }

    public function test_la_purga_de_jobs_fallidos_borra_los_de_mas_de_30_dias(): void
    {
        $this->travelTo(Carbon::parse(self::NOW));
        $insert = fn (int $daysAgo) => DB::table('failed_jobs')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'catalog',
            'payload' => '{}',
            'exception' => 'RuntimeException',
            'failed_at' => Carbon::now()->subDays($daysAgo),
        ]);
        $recent = $insert(29);
        $old = $insert(31);

        $this->artisan('queue:prune-failed --hours=720')->assertSuccessful();

        $this->assertDatabaseHas('failed_jobs', ['id' => $recent]);
        $this->assertDatabaseMissing('failed_jobs', ['id' => $old]);
    }

    public function test_las_dos_purgas_estan_programadas_a_diario(): void
    {
        // schedule:list carga routes/console.php, donde se registra la programación.
        Artisan::call('schedule:list');
        $events = collect(app(Schedule::class)->events());

        foreach (['notifications:prune' => '40 2 * * *', 'queue:prune-failed --hours=720' => '50 2 * * *'] as $command => $expression) {
            $event = $events->first(fn ($e) => str_contains((string) $e->command, $command));

            $this->assertNotNull($event, "Falta la tarea programada {$command}");
            $this->assertSame($expression, $event->expression);
            $this->assertTrue($event->withoutOverlapping, "{$command} debe llevar withoutOverlapping()");
        }
    }
}

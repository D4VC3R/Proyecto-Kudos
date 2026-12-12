<?php

namespace App\Console\Commands;

use App\Notifications\ContentRemovedNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Purga diaria de las notificaciones antiguas con los plazos de kudos.notifications. Son DELETE directos
 * sobre la tabla, sin cargar filas, así que se ejecuta en el propio scheduler (128M) sin encolar.
 * Ningún plazo baja de kudos.wishlist.release_lookback_days: si se pierde la marca de la caché, el aviso
 * de estreno revisa esos días y necesita sus avisos para no repetirlos.
 */
class PruneNotificationsCommand extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Borra las notificaciones que han superado su plazo de conservación';

    public function handle(): int
    {
        $now = Carbon::now();
        $contentRemoved = ContentRemovedNotification::class;

        $removedNotices = DB::table('notifications')
            ->where('type', $contentRemoved)
            ->where('created_at', '<', $now->copy()->subDays($this->retentionDays('content_removed_retention_days', 365)))
            ->delete();

        $read = DB::table('notifications')
            ->where('type', '<>', $contentRemoved)
            ->whereNotNull('read_at')
            ->where('created_at', '<', $now->copy()->subDays($this->retentionDays('read_retention_days', 90)))
            ->delete();

        $unread = DB::table('notifications')
            ->where('type', '<>', $contentRemoved)
            ->whereNull('read_at')
            ->where('created_at', '<', $now->copy()->subDays($this->retentionDays('unread_retention_days', 180)))
            ->delete();

        $this->info("Notificaciones borradas: {$read} leídas, {$unread} sin leer y {$removedNotices} avisos de contenido retirado.");

        return self::SUCCESS;
    }

    /**
     * Plazo configurado, nunca por debajo de la ventana de la wishlist (un valor menor o inválido la toma).
     */
    private function retentionDays(string $key, int $default): int
    {
        $lookback = max(0, (int) config('kudos.wishlist.release_lookback_days', 7));

        return max($lookback, (int) config("kudos.notifications.{$key}", $default));
    }
}

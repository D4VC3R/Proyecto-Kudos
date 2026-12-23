<?php

namespace App\Console\Commands;

use App\Notifications\ContentRemovedNotification;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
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
        $contentRemoved = ContentRemovedNotification::class;
        $others = DB::table('notifications')->where('type', '<>', $contentRemoved);

        $removedNotices = $this->prune(DB::table('notifications')->where('type', $contentRemoved), 'content_removed_retention_days');
        $read = $this->prune($others->clone()->whereNotNull('read_at'), 'read_retention_days');
        $unread = $this->prune($others->whereNull('read_at'), 'unread_retention_days');

        $this->info("Notificaciones borradas: {$read} leídas, {$unread} sin leer y {$removedNotices} avisos de contenido retirado.");

        return self::SUCCESS;
    }

    /**
     * El plazo nunca baja de la ventana de la wishlist: un valor menor o inválido la toma.
     */
    private function prune(Builder $notifications, string $retentionKey): int
    {
        $days = max(0, config('kudos.wishlist.release_lookback_days'), (int) config("kudos.notifications.{$retentionKey}"));

        return $notifications->where('created_at', '<', now()->subDays($days))->delete();
    }
}

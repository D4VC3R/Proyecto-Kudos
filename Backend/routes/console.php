<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/**
 * Recálculo diario de las medias de los ítems. El comando solo encola jobs en la cola 'catalog'.
 */
Schedule::command('items:recalculate-stats')->dailyAt('03:00')->withoutOverlapping();

/**
 * Personas afines de quienes han cambiado sus votos. Solo encola en 'catalog'. A las 02:00 UTC para acabar antes de
 * las purgas (02:40) y sin coincidir con las copias del host.
 */
Schedule::command('affinities:recalculate')->dailyAt('02:00')->withoutOverlapping();

/**
 * Recálculo semanal de quality_score (por si cambian las reglas o los patrones de config/catalog.php). Solo encola en 'catalog'.
 */
Schedule::command('items:recalculate-quality')->weeklyOn(1, '03:30')->withoutOverlapping();

/**
 * Catálogo (pipeline-catalogo §6). Los comandos catalog:* solo encolan jobs en 'catalog': el scheduler tiene 128M.
 * La excepción son las personas, que catalog:purge-stale purga con dos consultas.
 * Novedades de todas las categorías con proveedor (CATALOG_IMPORT_LIMIT por categoría).
 */
Schedule::command('catalog:fetch-new --all')->dailyAt('04:00')->withoutOverlapping();

/**
 * Fichas de las personas con títulos suficientes que faltan o tienen más de catalog.refresh_older_than_days días.
 */
Schedule::command('catalog:sync-people')->dailyAt('04:30')->withoutOverlapping();

/**
 * Refresco de los ítems sincronizados hace más de catalog.refresh_older_than_days días (catalog.refresh_batch al día, CATALOG_REFRESH_BATCH).
 */
Schedule::command('catalog:refresh')->dailyAt('05:00')->withoutOverlapping();

/**
 * Red de seguridad semanal de los términos de TMDB (domingo): desactiva y limpia lo que lleva más de 180 días sin refrescar.
 */
Schedule::command('catalog:purge-stale')->weeklyOn(0, '05:30')->withoutOverlapping();

/**
 * Relaciones entre ítems según Wikidata (martes): una petición por cada 50 ítems.
 */
Schedule::command('catalog:sync-relations')->weeklyOn(2, '05:30')->withoutOverlapping();

/**
 * Aviso de estreno de la wishlist: después del refresco del catálogo, que puede fijar o mover released_at.
 * Solo encola en 'default'; el job no repite avisos.
 */
Schedule::command('wishlist:notify-releases')->dailyAt('06:00')->withoutOverlapping();

/**
 * «Dónde verla»: plataformas consultadas hace catalog.watch_providers.refresh_days días. Después de catalog:refresh, que ya
 * las trae con la ficha.
 */
Schedule::command('catalog:sync-watch-providers')->dailyAt('06:30')->withoutOverlapping();

/**
 * Clima de los destinos que aún no se ha consultado. A diario para seguir donde se quedó y cubrir los destinos nuevos.
 */
Schedule::command('catalog:sync-climate')->dailyAt('07:00')->withoutOverlapping();

/**
 * Galería y portada de los destinos: los que no tienen y los de hace catalog.places.photos.refresh_days días.
 */
Schedule::command('catalog:sync-place-photos')->dailyAt('07:30')->withoutOverlapping();

/**
 * Purga diaria de las notificaciones con los plazos de config/kudos.php (notifications), que nunca bajan
 * de la ventana de la wishlist. DELETE directos en el scheduler. A las 02:40 UTC, antes de las tareas del
 * catálogo (03:00–07:30) y de las copias del host (03:30 y 03:45).
 */
Schedule::command('notifications:prune')->dailyAt('02:40')->withoutOverlapping();

/**
 * Purga diaria de las filas de las importaciones de valoraciones abandonadas (kudos.imports.retention_days).
 */
Schedule::command('imports:prune')->dailyAt('02:45')->withoutOverlapping();

/**
 * Purga diaria de las conexiones rotas cuyo plazo sin verse en «Almas gemelas» ya ha pasado.
 */
Schedule::call(fn () => DB::table('connection_breaks')
    ->where('created_at', '<=', now()->subDays(config('affinity.connections.hidden_days_after_break')))
    ->delete())->name('connection-breaks:prune')->dailyAt('02:55')->withoutOverlapping();

/**
 * Purga diaria del chat: las conversaciones cerradas (sus mensajes caen por la FK) y la copia de los mensajes reportados,
 * también si el reporte sigue pendiente. El reporte se queda, sin la copia ni el autor.
 */
Schedule::call(fn () => DB::table('conversations')
    ->where('closed_at', '<=', now()->subDays(config('kudos.chat.closed_retention_days')))
    ->delete())->name('conversations:prune')->dailyAt('02:30')->withoutOverlapping();
Schedule::call(fn () => DB::table('reports')
    ->whereNotNull('message_copy')
    ->where('created_at', '<=', now()->subMonths(config('kudos.chat.reported_copy_months')))
    ->update(['message_copy' => null, 'message_author_id' => null]))->name('reported-messages:prune')->dailyAt('02:35')->withoutOverlapping();

/**
 * Purga diaria de los jobs fallidos con más de 30 días: guardan el payload y la traza entera, y un proveedor
 * caído puede hacer fallar los refrescos de todo un día. 30 días dejan margen para revisarlos y reintentarlos.
 */
Schedule::command('queue:prune-failed --hours=720')->dailyAt('02:50')->withoutOverlapping();

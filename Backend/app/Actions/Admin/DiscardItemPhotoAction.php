<?php

namespace App\Actions\Admin;

use App\Jobs\Catalog\SyncPlacePhotosJob;
use App\Models\Item;
use App\Models\User;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Descarta para siempre una foto de un destino y busca otra. La de la galería se quita ya; la portada, cuando
 * SyncPlacePhotosJob tenga su sustituta o sepa que no la hay.
 */
class DiscardItemPhotoAction
{
    public function __construct(protected ModerationAuditLogger $moderationAuditLogger) {}

    public function execute(Item $item, User $admin, string $sourceUrl): Item
    {
        $discarded = DB::transaction(function () use ($item, $admin, $sourceUrl) {
            $locked = Item::query()->lockForUpdate()->findOrFail($item->getKey());

            $locked->update([
                'gallery' => collect($locked->gallery)->where('source_url', '!=', $sourceUrl)->values()->all(),
                'discarded_photos' => array_values(array_unique([...$locked->discarded_photos ?? [], $sourceUrl])),
                // Si la búsqueda falla, la repite catalog:sync-place-photos.
                'gallery_synced_at' => null,
            ]);

            $this->moderationAuditLogger->logItemModeration($locked, $admin, 'admin_discard_item_photo', ['source_url' => $sourceUrl]);

            return $locked;
        });

        SyncPlacePhotosJob::dispatch($item->id);

        return $discarded->fresh();
    }
}

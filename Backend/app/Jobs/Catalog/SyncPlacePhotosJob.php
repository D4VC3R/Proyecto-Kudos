<?php

namespace App\Jobs\Catalog;

use App\Catalog\Clients\CommonsClient;
use App\Catalog\Clients\WikimediaBusyException;
use App\Catalog\PlacePhotoFinder;
use App\Models\Item;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Busca la galería de un destino y, si su portada es mala, la cambia por una de las fotos encontradas (fuentes-externas §4).
 * Lo encolan catalog:sync-place-photos y el descarte de una foto por un admin. Cola 'catalog'.
 *
 * @phpstan-import-type Photo from CommonsClient
 */
class SyncPlacePhotosJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** El buscador de Commons se satura a menudo, y cada vez cuenta como un intento. */
    public int $tries = 40;

    public int $maxExceptions = 3;

    public array $backoff = [30, 120];

    public int $timeout = 120;

    /** Más que la espera con la que lo encola el comando y todos los intentos con las suyas. */
    public int $uniqueFor = 43200;

    public function __construct(public string $itemId)
    {
        $this->onQueue('catalog');
    }

    public function uniqueId(): string
    {
        return $this->itemId;
    }

    public function handle(PlacePhotoFinder $finder, CommonsClient $commons): void
    {
        $item = Item::query()->find($this->itemId);

        if ($item === null) {
            return;
        }

        try {
            // Una más, por si hace falta para la portada.
            $photos = $finder->find($item, config('catalog.places.photos.max') + 1);
        } catch (WikimediaBusyException|RequestException $e) {
            if ($e instanceof RequestException && $e->response->status() !== 429) {
                throw $e;
            }

            $this->retryLater();

            return;
        }

        // Un admin puede haber descartado una foto durante la búsqueda.
        $item->refresh();
        $discarded = $item->discarded_photos ?? [];
        $photos = collect($photos)->whereNotIn('source_url', $discarded)->values()->all();

        $cover = $item->images[0]['source_url'] ?? null;
        $newCover = $this->newCover($item, $photos, $commons);

        if ($newCover !== null) {
            if (! $this->changeCover($item, $newCover)) {
                $this->retryLater();

                return;
            }

            $photos = array_values(array_filter($photos, fn (array $photo) => $photo !== $newCover));
        } elseif (in_array($cover, $discarded, true)) {
            DownloadItemImagesJob::dispatchSync($item->id, []); // descartada y sin otra que poner
        }

        if (! $this->save($photos, $discarded, $newCover !== null ? $cover : null)) {
            $this->retryLater();
        }
    }

    /**
     * Guarda la galería. false si un admin ha descartado otra foto desde que se leyó $discarded: el job que encola se pierde,
     * porque este es único, así que hay que repetirlo para poner otra en su lugar.
     *
     * @param  list<Photo>  $photos
     * @param  list<string>  $discarded
     */
    private function save(array $photos, array $discarded, ?string $oldCover): bool
    {
        return DB::transaction(function () use ($photos, $discarded, $oldCover) {
            $item = Item::query()->lockForUpdate()->find($this->itemId);

            if ($item === null) {
                return true;
            }

            $current = $item->discarded_photos ?? [];
            $isUpToDate = $current === $discarded;

            // Sin tocar updated_at, como en SyncClimateJob.
            Item::withoutTimestamps(fn () => $item->update([
                'gallery' => collect($photos)
                    ->whereNotIn('source_url', $current)
                    ->take(config('catalog.places.photos.max'))
                    ->map(fn (array $photo) => ['thumb' => $photo['thumb'], 'large' => $photo['large'], ...CommonsClient::publishableCredit($photo)])
                    ->values()
                    ->all(),
                'gallery_synced_at' => $isUpToDate ? now() : null,
                'discarded_photos' => $oldCover !== null ? array_values(array_unique([...$current, $oldCover])) : $item->discarded_photos,
            ]));

            return $isUpToDate;
        });
    }

    /** Cada vez más tarde, hasta cinco minutos: insistir satura más el buscador. */
    private function retryLater(): void
    {
        $this->release(60 * min($this->attempts(), 5));
    }

    /**
     * Descarga la portada nueva. false si no ha podido: DownloadItemImagesJob deja la que había.
     *
     * @param  Photo  $photo
     */
    private function changeCover(Item $item, array $photo): bool
    {
        DownloadItemImagesJob::dispatchSync($item->id, [[
            'url' => CommonsClient::filePathUrl($photo['file_name'], config('catalog.places.image_width')),
            'role' => 'poster',
            ...CommonsClient::publishableCredit($photo),
        ]]);

        return ($item->refresh()->images[0]['source_url'] ?? null) === $photo['source_url'];
    }

    /**
     * La foto que sustituye a la portada, o null si la actual es buena o no hay ninguna mejor.
     *
     * @param  list<Photo>  $photos
     * @return Photo|null
     */
    private function newCover(Item $item, array $photos, CommonsClient $commons): ?array
    {
        $cover = $item->images[0]['source_url'] ?? null;
        $withBadge = collect($photos)->firstWhere('has_badge', true);
        $best = $withBadge ?? $photos[0] ?? null;

        if ($best === null || blank($item->images) || in_array($cover, $item->discarded_photos ?? [], true)) {
            return $best;
        }

        // Una portada que no es de Commons la ha puesto un admin.
        if (! str_starts_with((string) $cover, CommonsClient::FILE_PAGE_URL)) {
            return null;
        }

        $photo = $commons->photo(rawurldecode(Str::after($cover, CommonsClient::FILE_PAGE_URL)));

        // null: la han borrado de Commons.
        if ($photo === null || PlacePhotoFinder::isBadCover($photo)) {
            return $best;
        }

        // Una foto pequeña es del lugar: solo se cambia por otra que sea claramente mejor.
        return max($photo['width'], $photo['height']) < config('catalog.places.photos.min_cover_size') ? $withBadge : null;
    }
}

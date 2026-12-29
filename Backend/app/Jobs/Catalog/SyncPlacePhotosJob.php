<?php

namespace App\Jobs\Catalog;

use App\Catalog\Clients\CommonsClient;
use App\Catalog\Clients\RetryPolicy;
use App\Catalog\Clients\WikimediaBusyException;
use App\Catalog\PlacePhotoFinder;
use App\Models\Item;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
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

    /** Hasta cuándo (timestamp) ningún destino consulta Wikimedia. La comparten todos: si no, cada uno insistiría por su cuenta. */
    private const PAUSED_UNTIL = 'catalog:place-photos-paused-until';

    private const PAUSE_SECONDS = 300;

    /** Tras la pausa, los aplazados vuelven repartidos en este tiempo. */
    private const SPREAD_SECONDS = 900;

    /** Más que las 4 horas en las que el comando reparte su tanda, y menos que el día que falta para la siguiente. */
    private const DEADLINE_HOURS = 10;

    /** Sin límite: cada aplazamiento cuenta como un intento. Lo que se limita es el tiempo ($deadline). */
    public int $tries = 0;

    public int $maxExceptions = 3;

    /** Sin límite de intentos, un job que mata al worker (memoria, SIGKILL) se repetiría siempre: cuenta como un fallo. */
    public bool $countCrashesAsExceptions = true;

    public array $backoff = [30, 120];

    public int $timeout = 120;

    /** Más que DEADLINE_HOURS. */
    public int $uniqueFor = 43200;

    /**
     * Desde aquí (timestamp) ya no se aplaza: el destino sigue pendiente para la pasada del día siguiente. No es
     * retryUntil() porque, al vencer, Laravel lo daría por fallido, y quedarse sin turno no es un error.
     */
    public int $deadline = 0;

    public function __construct(public string $itemId)
    {
        $this->onQueue('catalog');
        $this->deadline = now()->addHours(self::DEADLINE_HOURS)->getTimestamp();
    }

    public function uniqueId(): string
    {
        return $this->itemId;
    }

    public function handle(PlacePhotoFinder $finder, CommonsClient $commons): void
    {
        $pause = Cache::get(self::PAUSED_UNTIL, 0) - now()->getTimestamp();

        if ($pause > 0) {
            $this->postpone($pause + random_int(0, self::SPREAD_SECONDS));

            return;
        }

        try {
            $this->sync($finder, $commons);
        } catch (WikimediaBusyException) {
            $this->pause(self::PAUSE_SECONDS);
        } catch (RequestException $e) {
            if ($e->response->status() !== 429) {
                throw $e;
            }

            $this->pause(max(self::PAUSE_SECONDS, RetryPolicy::retryAfterSeconds($e->response) ?? 0));
        }
    }

    private function pause(int $seconds): void
    {
        Cache::put(self::PAUSED_UNTIL, now()->getTimestamp() + $seconds, $seconds);
        $this->postpone($seconds + random_int(0, self::SPREAD_SECONDS));
    }

    private function sync(PlacePhotoFinder $finder, CommonsClient $commons): void
    {
        $item = Item::query()->find($this->itemId);

        if ($item === null) {
            return;
        }

        // Una más, por si hace falta para la portada.
        $photos = $finder->find($item, config('catalog.places.photos.max') + 1);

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

    /** Cada vez más tarde, hasta cinco minutos. */
    private function retryLater(): void
    {
        $this->postpone(60 * min($this->attempts(), 5));
    }

    private function postpone(int $seconds): void
    {
        if (now()->getTimestamp() + $seconds < $this->deadline) {
            $this->release($seconds);
        }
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

<?php

namespace App\Jobs;

use App\Models\Proposal;
use App\Services\Media\MediaManager;
use App\Services\Media\MediaStorage;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Genera las variantes de la imagen de una propuesta, las guarda en ella y borra las anteriores.
 */
class ProcessProposalImagesJob implements ShouldQueue
{
    use Queueable;

    /** @param  string  $rawImage  Ruta que devuelve TemporaryUploadStore::resolve(). */
    public function __construct(
        public Proposal $proposal,
        public string $rawImage,
    ) {}

    public function handle(MediaManager $mediaManager, MediaStorage $storage, TemporaryUploadStore $uploads): void
    {
        try {
            $image = [
                ...$mediaManager->processItemVariants(
                    Storage::disk(TemporaryUploadStore::DISK)->path($this->rawImage),
                    'proposals/'.$this->proposal->category()->value('slug').'/'.$this->proposal->id,
                ),
                'disk' => MediaStorage::DISK,
                'alt' => null,
                'order' => 0,
            ];
        } finally {
            // También si el procesado falla; si no, se quedaría para siempre en el disco local.
            $uploads->discard($this->rawImage);
        }

        // Bloqueada: con dos ediciones a la vez, cada job borra solo la imagen que ha sustituido él. Si acaban de
        // revisarla, no se toca: al aceptarla, la imagen anterior pasa a ser la del ítem.
        DB::transaction(function () use ($image, $storage) {
            $proposal = Proposal::whereIn('status', Proposal::OPEN_STATUSES)->lockForUpdate()->findOrFail($this->proposal->id);
            $previousPaths = $proposal->ownImagePaths();
            $proposal->update(['images' => [$image]]);

            // Después del commit: si la transacción se deshiciera, la propuesta seguiría apuntando a la anterior.
            DB::afterCommit(function () use ($previousPaths, $storage) {
                foreach ($previousPaths as $path) {
                    rescue(fn () => $storage->delete($path));
                }
            });
        });
    }
}

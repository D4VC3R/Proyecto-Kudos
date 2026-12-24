<?php

namespace App\Jobs;

use App\Models\Proposal;
use App\Services\Media\MediaManager;
use App\Services\Media\MediaStorage;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Genera las variantes de las imágenes de una propuesta y guarda sus rutas en ella.
 * Una imagen que falla se registra y se sigue con las demás.
 */
class ProcessProposalImagesJob implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $rawItems  Rutas que devuelve TemporaryUploadStore::resolve(). */
    public function __construct(
        public Proposal $proposal,
        public array $rawItems,
    ) {}

    public function handle(MediaManager $mediaManager, TemporaryUploadStore $uploads): void
    {
        $proposal = $this->proposal->fresh();
        if (! $proposal) {
            return;
        }

        $directory = 'proposals/'.$proposal->category()->value('slug').'/'.$proposal->id;
        $images = [];

        foreach ($this->rawItems as $tempPath) {
            try {
                $images[] = [
                    ...$mediaManager->processItemVariants(Storage::disk(TemporaryUploadStore::DISK)->path($tempPath), $directory),
                    'disk' => MediaStorage::DISK,
                    'alt' => null,
                    'order' => count($images),
                ];
            } catch (Throwable $exception) {
                Log::warning('No se pudo procesar imagen de propuesta.', [
                    'proposal_id' => $proposal->id,
                    'error' => $exception->getMessage(),
                ]);
            } finally {
                // También si el procesado falla; si no, se quedaría para siempre en el disco local.
                $uploads->discard($tempPath);
            }
        }

        $proposal->update(['images' => $images]);
    }
}

<?php

namespace App\Actions\Items;

use App\Data\SavedProposal;
use App\Jobs\ProcessProposalImagesJob;
use App\Models\Proposal;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Acción para crear una propuesta o editarla, con su imagen opcional.
 */
class SaveProposalAction
{
    public function __construct(protected TemporaryUploadStore $uploads) {}

    /**
     * Guarda la propuesta como pendiente y procesa su imagen (archivo subido o URL). Sin imagen nueva, o si falla,
     * conserva la que tuviera.
     *
     * @param  Proposal  $proposal  La que se edita, o una nueva sin guardar con su `creator_id`.
     * @param  array  $data  Los datos validados; `image_path` puede ser un archivo subido o una URL.
     *
     * @throws ValidationException si la imagen de la URL tiene demasiados píxeles (no se guarda nada).
     * @throws ConflictHttpException si la han revisado mientras se descargaba la imagen.
     */
    public function execute(Proposal $proposal, array $data): SavedProposal
    {
        $imagesFailed = false;
        try {
            $rawImage = $this->uploads->resolve($data['image_path'] ?? null);
        } catch (ImageTooLargeException $e) {
            throw ValidationException::withMessages(['image_path' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // Una URL que no se puede descargar no impide guardar la propuesta: es como si fallara el procesado.
            report($e);
            $rawImage = null;
            $imagesFailed = true;
        }
        unset($data['image_path']);

        try {
            DB::transaction(function () use ($proposal, $data) {
                // La descarga puede tardar: si entretanto la han aceptado, guardarla la reabriría y se podría aceptar otra vez.
                if ($proposal->exists && Proposal::whereIn('status', Proposal::OPEN_STATUSES)->lockForUpdate()->find($proposal->id) === null) {
                    throw new ConflictHttpException('Esta propuesta ya está revisada.');
                }

                $proposal->fill([...$data, 'status' => Proposal::STATUS_PENDING])->save();
            });
        } catch (\Throwable $e) {
            // Sin el job, nadie borraría el temporal.
            $this->uploads->discard($rawImage);

            throw $e;
        }

        if ($rawImage !== null) {
            try {
                ProcessProposalImagesJob::dispatchSync($proposal, $rawImage);
            } catch (\Throwable $e) {
                // La propuesta se guarda igualmente: el fallo se reporta y la respuesta lo indica.
                report($e);
                $imagesFailed = true;
            }
        }

        return new SavedProposal($proposal->fresh(), $imagesFailed);
    }
}

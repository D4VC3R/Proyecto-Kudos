<?php

namespace App\Actions\Items;

use App\Data\CreatedProposal;
use App\Jobs\ProcessProposalImagesJob;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\TemporaryUploadStore;
use Illuminate\Validation\ValidationException;

/**
 * Acción para crear una propuesta de creación, con su imagen opcional.
 * No usa transacción: la escritura es un único INSERT y las imágenes se procesan después.
 */
class CreateProposalAction
{
    public function __construct(protected TemporaryUploadStore $uploads) {}

    /**
     * Crea la propuesta pendiente y procesa su imagen (archivo subido o URL).
     *
     * @param  User  $creator  El usuario que propone.
     * @param  array  $data  Los datos validados; `image_path` puede ser un archivo subido o una URL.
     * @return CreatedProposal La propuesta creada y si falló el procesado de la imagen.
     *
     * @throws ValidationException si la imagen de la URL tiene demasiados píxeles (no se crea la propuesta).
     */
    public function execute(User $creator, array $data): CreatedProposal
    {
        $imagesFailed = false;
        try {
            $rawImage = $this->uploads->resolve($data['image_path'] ?? null);
        } catch (ImageTooLargeException $e) {
            throw ValidationException::withMessages(['image_path' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // Una URL que no se puede descargar no impide crear la propuesta: se crea sin imágenes, como si fallara el procesado.
            report($e);
            $rawImage = null;
            $imagesFailed = true;
        }
        unset($data['image_path']);

        $proposal = Proposal::create([
            ...$data,
            'creator_id' => $creator->id,
            'status' => Proposal::STATUS_PENDING,
            'images' => [],
        ]);

        if ($rawImage !== null) {
            try {
                ProcessProposalImagesJob::dispatchSync($proposal, [$rawImage]);
            } catch (\Throwable $e) {
                // La propuesta se crea igualmente, sin imágenes: el fallo se reporta y la respuesta lo indica.
                report($e);
                $imagesFailed = true;
            }
        }

        return new CreatedProposal($proposal->fresh(), $imagesFailed);
    }
}

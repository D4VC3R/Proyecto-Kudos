<?php

namespace App\Actions\Admin;

use App\Contracts\Media\MediaStorageInterface;
use App\Models\Item;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Account\KudosService;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Acción para revisar una propuesta de creación.
 */
class ReviewProposalAction
{
    public function __construct(
        protected KudosService $kudosService,
        protected ModerationAuditLogger $moderationAuditLogger,
        protected MediaStorageInterface $mediaStorage,
    ) {}

    /**
     * Revisa una propuesta, actualizando su estado y tomando las acciones correspondientes.
     *
     * @param  Proposal  $proposal  La propuesta a revisar.
     * @param  User  $admin  El administrador que realiza la revisión.
     * @param  string  $status  El nuevo estado de la propuesta (aceptada, rechazada, etc.).
     * @param  string|null  $adminNotes  Notas adicionales del administrador.
     * @return Proposal La propuesta actualizada con sus relaciones cargadas.
     *
     * @throws ConflictHttpException si la propuesta ya no está pendiente.
     * @throws \Throwable
     */
    public function execute(Proposal $proposal, User $admin, string $status, ?string $adminNotes): Proposal
    {
        return DB::transaction(function () use ($proposal, $admin, $status, $adminNotes) {

            $lockedProposal = Proposal::lockForUpdate()->find($proposal->id);

            // Otra revisión puede haberse colado entre la validación y el bloqueo: sin esto, dos aceptaciones crearían dos ítems.
            if ($lockedProposal->status !== Proposal::STATUS_PENDING) {
                throw new ConflictHttpException('Esta propuesta ya está revisada.');
            }

            $lockedProposal->update([
                'status' => $status,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'admin_notes' => $adminNotes,
            ]);

            // Auditoría
            $this->moderationAuditLogger->logProposalReview($lockedProposal, $admin, $status, $adminNotes);

            // Consecuencias
            if ($status === Proposal::STATUS_ACCEPTED) {
                $this->handleAcceptedProposal($lockedProposal);
            }

            if ($status === Proposal::STATUS_REJECTED) {
                $this->handleRejectedProposal($lockedProposal);
            }

            return $lockedProposal->fresh(['creator:id,username', 'category:id,name,slug', 'reviewer:id,username']);
        });
    }

    /**
     * Maneja las acciones necesarias cuando una propuesta es aceptada, (mover imágenes y crear el ítem).
     *
     * @param  Proposal  $proposal  La propuesta que ha sido aceptada.
     */
    private function handleAcceptedProposal(Proposal $proposal): void
    {
        $categorySlug = $proposal->category()->value('slug') ?? 'general';
        $images = [];
        $moves = [];

        foreach ($proposal->images ?? [] as $image) {
            $variants = is_array($image) ? ($image['variants'] ?? []) : [];
            $meta = is_array($image) ? ($image['meta'] ?? []) : [];
            $disk = is_array($image) ? ($image['disk'] ?? 'public') : 'public';
            $alt = is_array($image) ? ($image['alt'] ?? null) : null;
            $order = is_array($image) ? ($image['order'] ?? 0) : 0;

            if (empty($variants) || ! is_array($variants) || $disk !== 'public') {
                continue;
            }

            $movedVariants = [];
            foreach ($variants as $type => $path) {
                if (! is_string($path) || $path === '') {
                    continue;
                }

                $filename = basename($path);
                $targetPath = 'items/'.$categorySlug.'/'.$proposal->id.'/'.$filename;

                $movedVariants[$type] = $targetPath;
                $moves[] = [$path, $targetPath];
            }

            if (! empty($movedVariants)) {
                $images[] = [
                    'variants' => $movedVariants,
                    'meta' => $meta,
                    'disk' => 'public',
                    'alt' => $alt,
                    'order' => $order,
                ];
            }
        }

        // Los ficheros se mueven después del commit: si la transacción se deshace, siguen donde los espera
        // la propuesta. Un fallo al moverlos ya no puede deshacer la revisión, así que solo se reporta.
        DB::afterCommit(function () use ($moves) {
            foreach ($moves as [$from, $to]) {
                try {
                    $this->mediaStorage->move('public', $from, 'public', $to, 'public');
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        Item::create(array_merge(
            $proposal->only(['name', 'description', 'creator_id', 'category_id']),
            ['images' => $images]
        ));

        $creator = User::lockForUpdate()->findOrFail($proposal->creator_id);
        $this->kudosService->processProposalAccepted($creator, $proposal->id);
        $creator->increment('creations_accepted');
    }

    /**
     * Borra las imágenes de una propuesta rechazada: ya no se pueden editar ni convertir en ítem,
     * y si se quedaran en el disco entrarían en cada copia de seguridad.
     *
     * @param  Proposal  $proposal  La propuesta que ha sido rechazada.
     */
    private function handleRejectedProposal(Proposal $proposal): void
    {
        $paths = [];

        foreach ($proposal->images ?? [] as $image) {
            if (! is_array($image) || ($image['disk'] ?? 'public') !== 'public' || ! is_array($image['variants'] ?? null)) {
                continue;
            }

            foreach ($image['variants'] as $path) {
                // Solo lo que guarda el pipeline de propuestas: nunca la imagen de un ítem.
                if (is_string($path) && str_starts_with($path, 'proposals/')) {
                    $paths[] = $path;
                }
            }
        }

        if ($paths === []) {
            return;
        }

        // Sin las referencias, la propuesta no apunta a ficheros que ya no existen.
        $proposal->update(['images' => []]);

        // Después del commit, como al aceptar: si la transacción se deshace, la propuesta conserva sus imágenes.
        DB::afterCommit(function () use ($paths) {
            foreach ($paths as $path) {
                try {
                    $this->mediaStorage->delete('public', $path);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }
}

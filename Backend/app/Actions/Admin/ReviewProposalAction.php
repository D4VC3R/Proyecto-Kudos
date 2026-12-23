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
     * @throws ConflictHttpException si la propuesta ya no está pendiente.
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

            $this->moderationAuditLogger->logProposalReview($lockedProposal, $admin, $status, $adminNotes);

            if ($status === Proposal::STATUS_ACCEPTED) {
                $this->handleAcceptedProposal($lockedProposal);
            } elseif ($status === Proposal::STATUS_REJECTED) {
                $this->handleRejectedProposal($lockedProposal);
            }

            return $lockedProposal->fresh(Proposal::DETAIL_RELATIONS);
        });
    }

    /**
     * Crea el ítem con las imágenes de la propuesta y da los kudos a quien la hizo.
     */
    private function handleAcceptedProposal(Proposal $proposal): void
    {
        $directory = 'items/'.($proposal->category()->value('slug') ?? 'general').'/'.$proposal->id.'/';
        $images = [];
        $moves = [];

        foreach ($this->publicImages($proposal) as $image) {
            $variants = array_map(fn (string $path) => $directory.basename($path), $image['variants']);
            $moves += array_combine($image['variants'], $variants);

            $images[] = [
                'variants' => $variants,
                'meta' => $image['meta'] ?? [],
                'disk' => 'public',
                'alt' => $image['alt'] ?? null,
                'order' => $image['order'] ?? 0,
            ];
        }

        // Los ficheros se mueven después del commit: si la transacción se deshace, siguen donde los espera
        // la propuesta. Un fallo al moverlos ya no puede deshacer la revisión, así que solo se reporta.
        DB::afterCommit(function () use ($moves) {
            foreach ($moves as $from => $to) {
                rescue(fn () => $this->mediaStorage->move('public', $from, 'public', $to, 'public'));
            }
        });

        Item::create([...$proposal->only(['name', 'description', 'creator_id', 'category_id']), 'images' => $images]);

        $creator = User::lockForUpdate()->findOrFail($proposal->creator_id);
        $this->kudosService->processProposalAccepted($creator, $proposal->id);
        $creator->increment('creations_accepted');
    }

    /**
     * Borra las imágenes de una propuesta rechazada: ya no se pueden editar ni convertir en ítem,
     * y si se quedaran en el disco entrarían en cada copia de seguridad.
     */
    private function handleRejectedProposal(Proposal $proposal): void
    {
        // Solo lo que guarda el pipeline de propuestas: nunca la imagen de un ítem.
        $paths = collect($this->publicImages($proposal))->pluck('variants')->flatten()
            ->filter(fn (string $path) => str_starts_with($path, 'proposals/'));

        if ($paths->isEmpty()) {
            return;
        }

        // Sin las referencias, la propuesta no apunta a ficheros que ya no existen.
        $proposal->update(['images' => []]);

        // Después del commit, como al aceptar: si la transacción se deshace, la propuesta conserva sus imágenes.
        DB::afterCommit(fn () => $paths->each(function (string $path) {
            rescue(fn () => $this->mediaStorage->delete('public', $path));
        }));
    }

    /**
     * Las imágenes de la propuesta con archivos en el disco público, cada una solo con las variantes que tienen ruta.
     *
     * @return list<array<string, mixed>>
     */
    private function publicImages(Proposal $proposal): array
    {
        $images = [];

        foreach ($proposal->images ?? [] as $image) {
            if (! is_array($image) || ($image['disk'] ?? 'public') !== 'public' || ! is_array($image['variants'] ?? null)) {
                continue;
            }

            $image['variants'] = array_filter($image['variants'], fn ($path) => is_string($path) && $path !== '');

            if ($image['variants'] !== []) {
                $images[] = $image;
            }
        }

        return $images;
    }
}

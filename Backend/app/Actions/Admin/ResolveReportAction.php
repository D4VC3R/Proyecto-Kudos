<?php

namespace App\Actions\Admin;

use App\Contracts\Media\MediaStorageInterface;
use App\Models\ItemComment;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Models\UserList;
use App\Notifications\ContentRemovedNotification;
use App\Services\Admin\ModerationAuditLogger;
use App\Services\Items\HomeFeedService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Resuelve un reporte de contenido: descartarlo, ocultar el contenido o borrarlo.
 * Ocultar o borrar avisa al autor (ContentRemovedNotification) y cierra los demás reportes pendientes del mismo contenido.
 */
class ResolveReportAction
{
    public function __construct(
        protected ModerationAuditLogger $moderationAuditLogger,
        protected MediaStorageInterface $mediaStorage,
    ) {}

    /**
     * @return array{report: Report, content_action: string, closed_reports: int}
     *
     * @throws ConflictHttpException si el reporte ya está resuelto.
     * @throws \Throwable
     */
    public function execute(Report $report, User $admin, string $action, ?string $note): array
    {
        return DB::transaction(function () use ($report, $admin, $action, $note) {
            $locked = Report::query()->lockForUpdate()->findOrFail($report->id);

            if ($locked->status !== Report::STATUS_PENDING) {
                throw new ConflictHttpException('Este reporte ya está resuelto.');
            }

            $dismissed = $action === Report::ACTION_DISMISS;
            $outcome = $dismissed ? 'none' : $this->removeContent($locked, $admin, $action, $note);

            $closedIds = $dismissed ? collect([$locked->id]) : Report::query()
                ->pending()
                ->where('reportable_type', $locked->reportable_type)
                ->where('reportable_id', $locked->reportable_id)
                ->pluck('id');

            Report::query()->whereIn('id', $closedIds)->update([
                'status' => $dismissed ? Report::STATUS_DISMISSED : Report::STATUS_RESOLVED,
                'resolved_by' => $admin->id,
                'resolution_note' => $note,
                'resolved_at' => now(),
            ]);

            $this->moderationAuditLogger->logReportResolution($locked, $admin, $action, $note, [
                'content_action' => $outcome,
                'closed_report_ids' => $closedIds->all(),
            ]);

            return [
                'report' => Report::query()->withAdminRelations()->findOrFail($locked->id),
                'content_action' => $outcome,
                'closed_reports' => $closedIds->count(),
            ];
        }, 3); // El borrado de la cuenta del autor bloquea lo mismo en otro orden.
    }

    /**
     * Oculta o borra el contenido y avisa a su autor.
     *
     * @return string 'hidden', 'deleted' o, si el contenido ya no existe, 'none'.
     */
    private function removeContent(Report $report, User $admin, string $action, ?string $note): string
    {
        $content = $report->resolveReportable();

        if ($content === null) {
            return 'none';
        }

        $hide = $action === Report::ACTION_HIDE;
        // Lo que recibe el autor como motivo: la etiqueta del motivo y la nota (solo la nota con «otro»).
        $reason = $report->reason === 'otro' ? (string) $note : $report->reasonLabel().'. '.$note;

        // Un perfil y un mensaje no se ocultan: lo rechaza el Form Request.
        [$type, $author, $excerpt] = match (true) {
            $content instanceof ItemComment => $this->removeComment($content, $admin, $hide, $reason),
            $content instanceof UserList => $this->removeList($content, $hide),
            $content instanceof User => $this->clearProfile($content),
            $content instanceof Message => $this->deleteMessage($content),
        };
        $outcome = $hide ? ContentRemovedNotification::ACTION_HIDDEN : ContentRemovedNotification::ACTION_DELETED;

        $author?->notify(new ContentRemovedNotification($type, $excerpt, $outcome, $reason, config('kudos.legal.contact_email')));

        return $outcome;
    }

    /**
     * @return array{string, User|null, string} Tipo, autor y extracto para el aviso, como en los otros tres métodos.
     */
    private function removeComment(ItemComment $comment, User $admin, bool $hide, string $reason): array
    {
        $hide ? $comment->hideByModerator($admin->id, $reason) : $comment->delete();

        return ['comment', $comment->user, (string) $comment->content];
    }

    private function removeList(UserList $list, bool $hide): array
    {
        if ($hide) {
            // Se marca para que el dueño no pueda volver a publicarla.
            $list->forceFill(['visibility' => UserList::VISIBILITY_PRIVATE, 'hidden_by_moderation_at' => now()])->save();
        } else {
            $list->delete();
        }
        HomeFeedService::forgetCache();

        return ['list', $list->user, (string) $list->title];
    }

    /**
     * Borrar un perfil vacía su contenido público, no la cuenta.
     */
    private function clearProfile(User $user): array
    {
        $profile = $user->profile;
        $excerpt = (string) ($profile?->biography ?: $user->username);
        $avatar = $profile?->avatar;

        $profile?->update(['biography' => null, 'social_links' => null, 'city' => null, 'avatar' => null]);

        if (! empty($avatar)) {
            // Después del commit: si la transacción se deshiciera, el perfil seguiría apuntando a este fichero.
            DB::afterCommit(fn () => $this->mediaStorage->delete('public', $avatar));
        }

        return ['profile', $user, $excerpt];
    }

    /**
     * El aviso identifica el mensaje por la fecha, sin su texto.
     */
    private function deleteMessage(Message $message): array
    {
        $message->delete();

        return ['message', $message->sender, $message->created_at->format('d/m/Y')];
    }
}

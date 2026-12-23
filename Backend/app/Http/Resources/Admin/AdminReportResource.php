<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\Social\ReportResource;
use App\Models\ItemComment;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Reporte de contenido para la cola del administrador: añade la resolución, las personas
 * implicadas y un resumen del contenido reportado (`content`, null si ya no existe).
 *
 * @mixin Report
 */
class AdminReportResource extends ReportResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'resolution_note' => $this->resolution_note,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'reporter' => $this->person($this->reporter),
            'resolver' => $this->person($this->resolver),
            'content' => $this->content(),
        ];
    }

    /**
     * @return array{id: string, name: string}|null
     */
    private function person(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->username] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function content(): ?array
    {
        if ($this->reportable_type === Message::class) {
            return $this->messageContent();
        }

        if (! $this->relationLoaded('reportable') || $this->reportable === null) {
            return null;
        }

        $reportable = $this->reportable;

        if ($reportable instanceof ItemComment) {
            $slug = $reportable->item?->category?->slug;

            return [
                'excerpt' => Str::limit((string) $reportable->content, 200),
                'author' => $this->person($reportable->user),
                'is_hidden' => (bool) $reportable->is_hidden,
                'is_deleted' => $reportable->trashed(),
                'url' => $slug ? "/{$slug}/item/{$reportable->item_id}" : null,
            ];
        }

        if ($reportable instanceof UserList) {
            return [
                'excerpt' => $reportable->title,
                'author' => $this->person($reportable->user),
                'is_hidden' => $reportable->visibility === UserList::VISIBILITY_PRIVATE,
                'is_deleted' => $reportable->trashed(),
                'url' => $reportable->trashed() ? null : "/listas/{$reportable->slug}",
            ];
        }

        if ($reportable instanceof User) {
            $biography = $reportable->profile?->biography;

            return [
                'excerpt' => $reportable->username.($biography ? ' — '.Str::limit($biography, 150) : ''),
                'author' => $this->person($reportable),
                'is_hidden' => false,
                'is_deleted' => false,
                // Enlace al perfil público, si lo es; un perfil privado daría 404 también al admin.
                'url' => $reportable->hasPublicProfile() ? "/u/{$reportable->username}" : null,
            ];
        }

        return null;
    }

    /**
     * De la copia del reporte, nunca de la conversación. null cuando ya se ha borrado por su plazo.
     *
     * @return array<string, mixed>|null
     */
    private function messageContent(): ?array
    {
        if ($this->message_copy === null) {
            return null;
        }

        $reported = collect($this->message_copy)->firstWhere('is_reported', true);

        return [
            // Una recomendación puede ir sin texto.
            'excerpt' => Str::limit($reported['body'] !== '' ? $reported['body'] : $reported['item_name'], 200),
            'author' => $this->person($this->messageAuthor),
            'is_hidden' => false,
            'is_deleted' => $this->reportable === null,
            'url' => null,
            'messages' => $this->message_copy,
        ];
    }
}

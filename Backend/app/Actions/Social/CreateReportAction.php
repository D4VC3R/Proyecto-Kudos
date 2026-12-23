<?php

namespace App\Actions\Social;

use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Crea un reporte de contenido (DSA). Un usuario no puede tener dos reportes pendientes del mismo contenido.
 */
class CreateReportAction
{
    public const DUPLICATE_MESSAGE = 'Ya has reportado este contenido y está pendiente de revisión.';

    /** Mensajes anteriores y posteriores al reportado que se copian. */
    private const CONTEXT_MESSAGES = 5;

    /**
     * @throws ConflictHttpException si el usuario ya tiene un reporte pendiente de ese contenido.
     * @throws ValidationException si el mensaje se acaba de borrar.
     */
    public function execute(User $reporter, Model $reportable, string $reason, ?string $details): Report
    {
        if (! $reportable instanceof Message) {
            return $this->create($reporter, $reportable, $reason, $details);
        }

        return DB::transaction(
            fn () => $this->create($reporter, $reportable, $reason, $details, $this->copyMessage($reporter, $reportable)),
            3,
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function create(User $reporter, Model $reportable, string $reason, ?string $details, array $extra = []): Report
    {
        $alreadyPending = Report::query()
            ->pending()
            ->where('reporter_id', $reporter->id)
            ->where('reportable_type', $reportable->getMorphClass())
            ->where('reportable_id', $reportable->getKey())
            ->exists();

        if ($alreadyPending) {
            throw new ConflictHttpException(self::DUPLICATE_MESSAGE);
        }

        try {
            return Report::create([
                'reporter_id' => $reporter->id,
                'reportable_type' => $reportable->getMorphClass(),
                'reportable_id' => $reportable->getKey(),
                'reason' => $reason,
                'details' => $details,
                ...$extra,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Carrera: otra petición creó el mismo reporte entre la comprobación y el insert (índice parcial único).
            throw new ConflictHttpException(self::DUPLICATE_MESSAGE);
        }
    }

    /**
     * El mensaje y los de alrededor tal como están ahora: así no se pierden si su autor los borra o la conversación se purga.
     *
     * @return array{message_author_id: string|null, message_copy: list<array{body: string, item_name?: string, sent_at: string, sent_by: string, is_reported: bool}>}
     */
    private function copyMessage(User $reporter, Message $message): array
    {
        $around = fn () => Message::query()->with(['item' => fn (BelongsTo $item) => $item->withTrashed()])->where('conversation_id', $message->conversation_id);

        try {
            // Con las filas bloqueadas ninguna de las dos cuentas se puede borrar a medias. La del autor puede no existir ya.
            User::query()->whereKey([$reporter->id, $message->sender_id])->orderBy('id')->lockForUpdate()->get()->findOrFail($reporter->id);
            $reported = $around()->findOrFail($message->id);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['reportable_id' => 'El contenido que intentas reportar no existe.']);
        }

        $before = $around()->where('position', '<', $reported->position)->orderByDesc('position')->limit(self::CONTEXT_MESSAGES)->get();
        $after = $around()->where('position', '>', $reported->position)->orderBy('position')->limit(self::CONTEXT_MESSAGES)->get();

        return [
            'message_author_id' => $reported->sender_id,
            'message_copy' => $before->reverse()->push($reported)->concat($after)
                ->map(fn (Message $copied) => [
                    'body' => $copied->body,
                    ...($copied->item === null ? [] : ['item_name' => $copied->item->name]),
                    'sent_at' => $copied->created_at->toIso8601String(),
                    'sent_by' => $copied->sender_id === $reported->sender_id ? 'author' : 'reporter',
                    'is_reported' => $copied->is($reported),
                ])->values()->all(),
        ];
    }
}

<?php

namespace App\Http\Requests\Social;

use App\Models\ItemComment;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el reporte de un contenido (DSA): comentario, lista pública, perfil o mensaje recibido.
 */
class StoreReportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reportable_type' => ['required', 'string', Rule::in(array_keys(Report::REPORTABLE_TYPES))],
            'reportable_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', Rule::in(array_keys(Report::REASON_LABELS))],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason,otro'],
        ];
    }

    /**
     * El contenido reportado, o null si no existe o no puede verlo. Se resuelve una sola vez.
     */
    public function reportable(): ?Model
    {
        $id = $this->input('reportable_id');

        return once(fn () => match ($this->input('reportable_type')) {
            'comment' => ItemComment::query()->find($id),
            'list' => UserList::query()->where('visibility', '!=', UserList::VISIBILITY_PRIVATE)->find($id),
            'user' => User::query()->find($id),
            // Basta con participar en la conversación, aunque ya esté cerrada: quien acosa y rompe la conexión no se libra.
            'message' => Message::query()->whereHas('conversation', fn ($query) => $query->of($this->user()))->find($id),
            default => null,
        });
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $reportable = $this->reportable();

            if ($reportable === null) {
                $validator->errors()->add('reportable_id', 'El contenido que intentas reportar no existe.');

                return;
            }

            if (Report::authorIdOf($reportable) === $this->user()->id) {
                $validator->errors()->add('reportable_id', 'No puedes reportar tu propio contenido.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'reportable_type.required' => 'Indica qué tipo de contenido quieres reportar.',
            'reportable_id.required' => 'Indica qué contenido quieres reportar.',
            'reason.required' => 'Elige un motivo.',
            'details.required_if' => 'Cuéntanos el motivo si eliges «Otro».',
        ];
    }
}

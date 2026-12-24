<?php

namespace App\Http\Requests\Items;

use App\Models\Proposal;
use App\Rules\FileOrUrl;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Gestiona y valida las peticiones de actualización de propuestas por parte de usuarios.
 */
class UpdateProposalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'min:20', 'max:2000'],
            'image_path' => ['nullable', new FileOrUrl],
            'category_id' => ['sometimes', 'required', 'uuid', 'exists:categories,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Al autor ya se lo impide la policy; a la administración, no.
            if (! in_array($this->route('proposal')->status, Proposal::OPEN_STATUSES, true)) {
                $validator->errors()->add('proposal', 'Solo se pueden editar o reenviar propuestas en estado pending o changes_requested.');
            }
        });
    }
}

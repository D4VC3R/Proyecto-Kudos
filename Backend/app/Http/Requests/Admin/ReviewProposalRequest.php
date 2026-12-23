<?php

namespace App\Http\Requests\Admin;

use App\Models\Proposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Gestiona y valida las decisiones de la administración sobre una propuesta.
 */
class ReviewProposalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                Rule::in([
                    Proposal::STATUS_ACCEPTED,
                    Proposal::STATUS_REJECTED,
                    Proposal::STATUS_CHANGES_REQUESTED,
                ]),
            ],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->route('proposal')->status !== Proposal::STATUS_PENDING) {
                $validator->errors()->add('proposal', 'Solo se pueden revisar propuestas en estado pending.');
            }

            if (in_array($this->input('status'), [Proposal::STATUS_REJECTED, Proposal::STATUS_CHANGES_REQUESTED], true) && empty($this->input('admin_notes'))) {
                $validator->errors()->add('admin_notes', 'admin_notes es obligatorio para rejected o changes_requested.');
            }
        });
    }
}

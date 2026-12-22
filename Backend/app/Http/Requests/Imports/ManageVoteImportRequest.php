<?php

namespace App\Http\Requests\Imports;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Autoriza ver, confirmar y cancelar una importación propia.
 */
class ManageVoteImportRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->route('voteImport'));
    }

    public function rules(): array
    {
        return [];
    }
}

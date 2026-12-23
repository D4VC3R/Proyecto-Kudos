<?php

namespace App\Http\Requests\Admin;

use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Gestiona y valida las peticiones de listado de la cola de reportes por parte de administradores.
 */
class ListAdminReportsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in([Report::STATUS_PENDING, Report::STATUS_RESOLVED, Report::STATUS_DISMISSED])],
            'reportable_type' => ['sometimes', 'string', Rule::in(array_keys(Report::REPORTABLE_TYPES))],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}

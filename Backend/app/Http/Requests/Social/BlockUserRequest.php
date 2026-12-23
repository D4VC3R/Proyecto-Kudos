<?php

namespace App\Http\Requests\Social;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Valida a quién se bloquea. La administración no bloquea ni puede ser bloqueada: tiene que poder moderar.
 */
class BlockUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->user()->hasRole('admin');
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $target = $this->route('user');

                if ($target->is($this->user())) {
                    $validator->errors()->add('user', 'No puedes bloquearte a ti mismo.');
                } elseif ($target->hasRole('admin')) {
                    $validator->errors()->add('user', 'No puedes bloquear a la administración.');
                }
            },
        ];
    }
}

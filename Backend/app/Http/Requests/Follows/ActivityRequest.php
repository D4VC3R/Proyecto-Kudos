<?php

namespace App\Http\Requests\Follows;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Validator;

/**
 * Valida el cursor de la actividad: uno manipulado llegaría a la consulta y daría un 500.
 */
class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'cursor' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                $isValid = Validator::make(Cursor::fromEncoded($value)?->toArray() ?? [], [
                    'happened_at' => ['required', 'date_format:Y-m-d H:i:s'],
                    'id' => ['required', 'uuid'],
                ])->passes();

                if (! $isValid) {
                    $fail('El cursor no es válido.');
                }
            }],
        ];
    }
}

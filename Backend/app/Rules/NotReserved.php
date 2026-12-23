<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rechaza los nombres reservados por las rutas de primer nivel del frontend (config/catalog.php → reserved_slugs).
 * No distingue mayúsculas: React Router tampoco las distingue, así que "Buscar" también taparía /buscar.
 */
class NotReserved implements ValidationRule
{
    /** @param  list<string>  $reserved */
    private function __construct(private readonly array $reserved, private readonly string $message) {}

    public static function slug(): self
    {
        return new self(config('catalog.reserved_slugs'), 'Ese slug está reservado para una página de la web; elige otro.');
    }

    /** Además de las rutas, los nombres que suplantarían a la plataforma o a su equipo. */
    public static function username(): self
    {
        return new self(
            [...config('kudos.profiles.reserved_usernames'), ...config('catalog.reserved_slugs')],
            'Ese nombre de usuario está reservado; elige otro.',
        );
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && in_array(mb_strtolower($value), array_map('mb_strtolower', $this->reserved), true)) {
            $fail($this->message);
        }
    }
}

<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Dirección de un servicio push conocido (config/kudos.php → push.hosts). El servidor hace peticiones a ella: con
 * cualquier otra, una cuenta podría usarlo para llegar a la red interna o a la web de un tercero.
 */
class PushEndpoint implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Sin usuario, puerto ni caracteres raros: así el host leído aquí es el mismo al que irá la petición.
        $isUrl = is_string($value) && preg_match('~^https://([a-z0-9.-]+)/[\x21-\x7e]+$~iD', $value, $matches) === 1;

        if (! $isUrl || ! Str::is(config('kudos.push.hosts'), strtolower($matches[1]))) {
            $fail('El servicio de avisos de este navegador no es válido.');
        }
    }
}

<?php

namespace App\Support;

use Random\Randomizer;
use SensitiveParameter;

/**
 * Código con el que se recupera una cuenta sin correo: 20 símbolos al azar de 31 (unos 99 bits), en grupos de cuatro.
 */
final class RecoveryCode
{
    /** Sin 0/O ni 1/I/L, que se confunden al copiarlos a mano. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function generate(): string
    {
        return implode('-', str_split((new Randomizer)->getBytesFromString(self::ALPHABET, 20), 4));
    }

    /**
     * Hash que se guarda. Da igual escribir el código en minúsculas, con espacios o sin guiones.
     * Basta SHA-256, como en los tokens de Sanctum: un valor al azar de este tamaño no se adivina, y comprobarlo
     * tarda lo mismo exista o no la cuenta.
     */
    public static function hash(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', preg_replace('/[^A-Z0-9]/', '', strtoupper($code)));
    }
}

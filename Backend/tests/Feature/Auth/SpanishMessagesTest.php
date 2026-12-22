<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Mensajes de autenticación y validación en español.
 */
class SpanishMessagesTest extends TestCase
{
    public function test_el_mensaje_de_auth_failed_sale_en_espanol(): void
    {
        // El login responde 401 "Credenciales inválidas." y no deja pasar este texto: se comprueba la traducción.
        $this->assertSame('Estas credenciales no coinciden con nuestros registros.', __('auth.failed'));
    }

    public function test_los_mensajes_de_validacion_por_defecto_salen_en_espanol(): void
    {
        $errors = Validator::make(['email' => 'no-es-un-correo'], ['email' => 'email'])->errors();

        $this->assertSame('El campo correo electrónico debe ser una dirección de correo válida.', $errors->first('email'));
    }
}

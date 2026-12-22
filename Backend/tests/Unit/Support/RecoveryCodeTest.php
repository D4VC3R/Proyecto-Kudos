<?php

namespace Tests\Unit\Support;

use App\Support\RecoveryCode;
use PHPUnit\Framework\TestCase;

class RecoveryCodeTest extends TestCase
{
    public function test_el_codigo_va_en_grupos_sin_caracteres_que_se_confundan(): void
    {
        $code = RecoveryCode::generate();

        $this->assertMatchesRegularExpression('/^([2-9A-HJKMNP-Z]{4}-){4}[2-9A-HJKMNP-Z]{4}$/D', $code);
        $this->assertNotSame($code, RecoveryCode::generate());
    }

    public function test_el_hash_no_depende_de_mayusculas_guiones_ni_espacios(): void
    {
        $hash = RecoveryCode::hash('ABCD-EFGH-2345-6789-JKMN');

        $this->assertSame($hash, RecoveryCode::hash(' abcd efgh 23456789–jkmn'));
        $this->assertNotSame($hash, RecoveryCode::hash('ABCD-EFGH-2345-6789-JKMP'));
    }
}

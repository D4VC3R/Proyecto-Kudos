<?php

namespace Tests\Unit\Catalog\Support;

use App\Catalog\Support\Country;
use PHPUnit\Framework\TestCase;

class CountryTest extends TestCase
{
    public function test_el_nombre_sale_en_espanol_y_es_null_si_intl_no_conoce_el_codigo(): void
    {
        $this->assertSame('Estados Unidos', Country::name('us'));
        $this->assertNull(Country::name('XC'));
    }

    public function test_los_nombres_en_espanol_y_en_ingles_llevan_al_qid_de_su_pais(): void
    {
        $qids = Country::qidsByName();

        // Los 249 de ISO 3166-1 y Kosovo.
        $this->assertCount(250, array_unique($qids));
        $this->assertArrayNotHasKey('', $qids);
        $this->assertSame('Q30', $qids['Estados Unidos']);
        $this->assertSame('Q30', $qids['United States']);
        $this->assertSame('Q230', $qids['Georgia']);
        $this->assertSame('Q32', $qids['Luxemburgo']);
    }
}

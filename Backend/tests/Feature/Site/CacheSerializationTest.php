<?php

namespace Tests\Feature\Site;

use Illuminate\Support\Facades\Cache;
use stdClass;
use Tests\TestCase;

/**
 * La caché no deserializa objetos: un valor manipulado en Redis o en la tabla de caché
 * no puede reconstruir una clase al leerse.
 */
class CacheSerializationTest extends TestCase
{
    public function test_un_objeto_cacheado_no_se_reconstruye_al_leerlo(): void
    {
        $store = Cache::build(['driver' => 'array', 'serialize' => true]);
        $object = new stdClass;
        $object->name = 'kudos';

        $store->put('kudos:objeto', $object, 60);

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $store->get('kudos:objeto'));
    }

    public function test_los_arrays_y_escalares_cacheados_se_leen_igual(): void
    {
        $store = Cache::build(['driver' => 'array', 'serialize' => true]);
        $value = ['ids' => ['a', 'b'], 'total' => 2, 'score' => 7.5, 'label' => null];

        $store->put('kudos:array', $value, 60);

        $this->assertSame($value, $store->get('kudos:array'));
    }
}

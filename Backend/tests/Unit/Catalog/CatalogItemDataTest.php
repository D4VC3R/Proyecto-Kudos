<?php

namespace Tests\Unit\Catalog;

use App\Catalog\CatalogItemData;
use ReflectionClass;
use Tests\TestCase;

class CatalogItemDataTest extends TestCase
{
    public function test_with_description_devuelve_una_copia_que_solo_cambia_la_descripcion(): void
    {
        // Un valor distinto del de por defecto para cada parámetro del constructor: si se añade un campo y
        // withDescription() no lo copia, el test falla.
        $arguments = [];

        foreach ((new ReflectionClass(CatalogItemData::class))->getConstructor()->getParameters() as $parameter) {
            $arguments[$parameter->getName()] = match (ltrim((string) $parameter->getType(), '?')) {
                'array' => [['clave' => 'valor-'.$parameter->getName()]],
                'float' => 42.5,
                'bool' => true,
                default => 'valor-'.$parameter->getName(),
            };
        }

        $data = new CatalogItemData(...$arguments);
        $copy = $data->withDescription('Otra.', 'wikipedia_es', 'https://es.wikipedia.org/wiki/Otra');

        $this->assertSame($arguments, get_object_vars($data));
        $this->assertSame([
            ...$arguments,
            'description' => 'Otra.',
            'descriptionSource' => 'wikipedia_es',
            'descriptionUrl' => 'https://es.wikipedia.org/wiki/Otra',
        ], get_object_vars($copy));
    }
}

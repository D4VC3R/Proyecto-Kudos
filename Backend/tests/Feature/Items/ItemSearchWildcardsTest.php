<?php

namespace Tests\Feature\Items;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Los comodines de LIKE (%, _ y \) que escribe el usuario en la búsqueda se tratan como texto literal.
 * En /api/items "search" exige al menos 2 caracteres, así que ahí se prueba con "0%" y "_1";
 * los comodines sueltos se prueban en /api/admin/items, que no tiene mínimo.
 */
class ItemSearchWildcardsTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    #[TestWith(['/api/items', '0%', 'Descuento del 100%', 'Episodio 1000'])]
    #[TestWith(['/api/items', '_1', 'Pack_1', 'Pack 1'])]
    #[TestWith(['/api/admin/items', '%', 'Rebajas 100%', 'Matrix'])]
    #[TestWith(['/api/admin/items', '_', 'snake_case', 'Matrix'])]
    #[TestWith(['/api/admin/items', '\\', 'C:\\Juegos', 'Rebajas 100%'])]
    public function test_buscar_un_comodin_solo_devuelve_los_items_que_lo_contienen(string $uri, string $search, string $found, string $other): void
    {
        $this->actingAsAdmin();
        $category = $this->createCategory();
        $this->createItem($category, ['name' => $found]);
        $this->createItem($category, ['name' => $other]);

        $response = $this->getJson($uri.'?'.http_build_query(['search' => $search]))->assertOk();

        $this->assertSame([$found], $response->json('data.*.name'));
    }
}

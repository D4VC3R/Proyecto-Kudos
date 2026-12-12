<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de los tests E2E de Playwright (Frontend/e2e): categorías, roles y dos ítems con ID fijo.
 * No crea usuarios: cada test registra el suyo, así los tests no comparten votos ni listas y un
 * reintento empieza de cero. Ver docs/frontend/e2e.md.
 */
class E2eSeeder extends Seeder
{
    /** Único ítem de la categoría series: es el que sale en la cola de votación. */
    public const VOTE_ITEM_ID = '0e2e0000-0000-4000-8000-000000000001';

    /** Ítem de películas que los tests añaden a una lista. */
    public const LIST_ITEM_ID = '0e2e0000-0000-4000-8000-000000000002';

    /**
     * Siembra las categorías, los permisos, los roles y los ítems de los tests E2E.
     *
     * @throws RuntimeException Si se ejecuta en producción.
     */
    public function run(): void
    {
        // Estos datos solo sirven a los tests: en producción ensuciarían el catálogo.
        if (app()->isProduction()) {
            throw new RuntimeException('E2eSeeder no se ejecuta en producción.');
        }

        $this->call([
            CategorySeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);

        // Con descripción larga y fecha de estreno, quality_score supera el umbral de la cola de votación.
        $this->createItem(self::VOTE_ITEM_ID, 'series', 'Serie de prueba E2E', '2021-03-14');
        $this->createItem(self::LIST_ITEM_ID, 'peliculas', 'Película de prueba E2E', '2019-10-05');
    }

    /** Crea un ítem activo y sin creador, como los importados del catálogo. */
    private function createItem(string $id, string $categorySlug, string $name, string $releasedAt): void
    {
        $item = new Item([
            'name' => $name,
            'description' => "$name: una ficha inventada para los tests de punta a punta, con texto suficiente para contar como descripción útil.",
            'images' => [],
            'status' => Item::STATUS_ACTIVE,
            'category_id' => Category::query()->where('slug', $categorySlug)->firstOrFail()->id,
            'released_at' => $releasedAt,
        ]);
        $item->id = $id;
        $item->save();
    }
}

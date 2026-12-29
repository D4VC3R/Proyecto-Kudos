<?php

namespace Database\Seeders;

use App\Actions\Account\RegisterUserAction;
use App\Catalog\Support\Sources;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCredit;
use App\Models\ItemRelation;
use App\Models\Person;
use App\Notifications\UsernameAssignedNotification;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de los tests E2E de Playwright (Frontend/e2e): categorías, roles, diez ítems con ID fijo, una
 * persona, una cuenta con correo y una administradora, que no se pueden crear por la API. Los demás tests registran su
 * propia cuenta, así no comparten votos ni listas y un reintento empieza de cero. Ver docs/frontend/e2e.md.
 */
class E2eSeeder extends Seeder
{
    /** Único ítem de la categoría series: es el que sale en la cola de votación. */
    public const VOTE_ITEM_ID = '0e2e0000-0000-4000-8000-000000000001';

    /** Ítem de películas que los tests añaden a una lista. Está ambientado en el destino. */
    public const LIST_ITEM_ID = '0e2e0000-0000-4000-8000-000000000002';

    /**
     * Los dos únicos videojuegos, sin géneros ni plataformas en común: los tests filtran Explorar por ellos. Son de
     * la misma década, así que cada uno es el único similar del otro: guardar uno en la wishlist recomienda el otro.
     */
    public const FILTER_ITEM_ID = '0e2e0000-0000-4000-8000-000000000003';

    public const OTHER_FILTER_ITEM_ID = '0e2e0000-0000-4000-8000-000000000004';

    /** Único destino. Con los cuatro anteriores son los ítems que hacen falta en común para calcular una afinidad. */
    public const PLACE_ITEM_ID = '0e2e0000-0000-4000-8000-000000000005';

    /** Dramas de los 90. Con los cinco anteriores son diez ítems: los que hay que valorar para tener ADN cultural. */
    public const DRAMA_ITEM_IDS = [
        '0e2e0000-0000-4000-8000-000000000006',
        '0e2e0000-0000-4000-8000-000000000007',
        '0e2e0000-0000-4000-8000-000000000008',
        '0e2e0000-0000-4000-8000-000000000009',
        '0e2e0000-0000-4000-8000-000000000010',
    ];

    /** Persona con página: actúa en los dramas 3 y 4, y dirige el 4. */
    public const PERSON = ['name' => 'Sofía Intérprete', 'slug' => 'sofia-interprete'];

    /** Cuenta con correo, que el registro no pide, con el aviso de su nombre de usuario. */
    public const EMAIL_USER = ['username' => 'cuenta_con_correo', 'email' => 'cuenta@kudos.test', 'password' => 'contrasena-e2e-1234'];

    /** Administradora que modera en los tests. */
    public const ADMIN_USER = ['username' => 'administradora_e2e', 'password' => 'contrasena-e2e-1234'];

    /**
     * Siembra las categorías, los roles, los ítems y las cuentas de los tests E2E.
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
            RoleSeeder::class,
        ]);

        // Con descripción larga y fecha de estreno, quality_score supera el umbral de la cola de votación.
        $this->createItem(self::VOTE_ITEM_ID, 'series', 'Serie de prueba E2E', '2021-03-14');
        $this->createItem(self::LIST_ITEM_ID, 'peliculas', 'Película de prueba E2E', '2019-10-05');
        $this->createItem(self::FILTER_ITEM_ID, 'videojuegos', 'Juego de rol E2E', '2020-05-20', [
            'year' => 2020, 'genres' => ['Rol'], 'platforms' => ['PC'],
        ]);
        $this->createItem(self::OTHER_FILTER_ITEM_ID, 'videojuegos', 'Juego de estrategia E2E', '2022-11-09', [
            'year' => 2022, 'genres' => ['Estrategia'], 'platforms' => ['Switch'],
        ]);
        $this->createItem(self::PLACE_ITEM_ID, 'destinos', 'Destino de prueba E2E', '2018-06-01');
        foreach (self::DRAMA_ITEM_IDS as $index => $id) {
            $this->createItem($id, 'peliculas', 'Drama E2E '.($index + 1), '1994-03-0'.($index + 1), ['genres' => ['Drama']], match ($index) {
                0 => ['link' => 'https://www.themoviedb.org', 'subscription' => [['id' => 8, 'name' => 'Netflix', 'logo_url' => null]], 'free' => [], 'rent' => [], 'buy' => []],
                1 => ['link' => 'https://www.themoviedb.org', 'subscription' => [], 'free' => [['id' => 541, 'name' => 'RTVE Play', 'logo_url' => null]], 'rent' => [], 'buy' => []],
                default => null,
            });
        }

        $this->createPerson();

        Item::query()->whereKey(self::PLACE_ITEM_ID)->update(['wikidata_id' => 'Q1']);
        ItemRelation::query()->insert(['item_id' => self::LIST_ITEM_ID, 'type' => ItemRelation::TYPE_SET_IN, 'target_wikidata_id' => 'Q1']);

        [$user] = app(RegisterUserAction::class)->execute(self::EMAIL_USER);
        // Una cuenta anterior a los nombres de usuario: con correo y sin código de recuperación.
        $user->forceFill(['email' => self::EMAIL_USER['email'], 'recovery_code_hash' => null])->save();
        $user->notify(new UsernameAssignedNotification);

        [$admin] = app(RegisterUserAction::class)->execute(self::ADMIN_USER);
        $admin->syncRoles('admin');
    }

    private function createPerson(): void
    {
        $person = Person::query()->create([...self::PERSON, 'last_synced_at' => now(), 'profile_synced_at' => now()]);
        $person->sources()->create(['provider' => Sources::TMDB, 'external_id' => '1']);
        foreach ([[2, ItemCredit::ROLE_CAST], [3, ItemCredit::ROLE_CAST], [3, ItemCredit::ROLE_DIRECTOR]] as [$drama, $role]) {
            ItemCredit::query()->insert(['item_id' => self::DRAMA_ITEM_IDS[$drama], 'person_id' => $person->id, 'role' => $role, 'position' => 0]);
        }
    }

    /**
     * Crea un ítem activo y sin creador, como los importados del catálogo.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createItem(string $id, string $categorySlug, string $name, string $releasedAt, array $attributes = [], ?array $watchProviders = null): void
    {
        $item = new Item([
            'name' => $name,
            'description' => "$name: una ficha inventada para los tests de punta a punta, con texto suficiente para contar como descripción útil.",
            'images' => [],
            'status' => Item::STATUS_ACTIVE,
            'category_id' => Category::query()->where('slug', $categorySlug)->firstOrFail()->id,
            'released_at' => $releasedAt,
            'attributes' => $attributes,
            'watch_providers' => $watchProviders,
        ]);
        $item->id = $id;
        $item->save();
    }
}

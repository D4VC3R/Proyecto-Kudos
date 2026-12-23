<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Siembra la base mínima: categorías, roles y usuarios. El catálogo lo importa catalog:fetch-new y los votos de
 * prueba van aparte, con VoteSeeder, porque necesitan ítems (docs/infra/entorno-local.md §3).
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
        ]);

        $this->command->info('Seeding completado.');
    }
}

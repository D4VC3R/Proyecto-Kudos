<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Crea `musica`, inactiva hasta que se importe su primer título. En una base sin sembrar no hace nada: la crea CategorySeeder.
     */
    public function up(): void
    {
        if (DB::table('categories')->doesntExist()) {
            return;
        }

        DB::table('categories')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'name' => 'Música',
            'slug' => 'musica',
            'description' => 'Discos de siempre y novedades de todos los géneros: puntúa los que has escuchado, guarda los pendientes y descubre los favoritos de la comunidad.',
            'icon' => 'disc-3',
            'sort_order' => 5,
            'is_active' => false,
            // Esquema escrito aquí, no leído del proveedor: la migración aplica siempre el mismo aunque la constante cambie.
            'attribute_schema' => json_encode([
                ['key' => 'artist', 'label' => 'Artista', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
                ['key' => 'year', 'label' => 'Año', 'type' => 'integer', 'filterable' => true, 'show_in_card' => true],
                ['key' => 'genres', 'label' => 'Géneros', 'type' => 'tags', 'filterable' => true, 'show_in_card' => true],
                ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => false],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Con títulos no se puede borrar (la clave foránea lo impide): se queda, inactiva. */
    public function down(): void
    {
        DB::table('categories')->where('slug', 'musica')->update(['is_active' => false]);
        DB::table('categories')->where('slug', 'musica')
            ->whereNotExists(fn ($items) => $items->from('items')->whereColumn('items.category_id', 'categories.id'))
            ->delete();
    }
};

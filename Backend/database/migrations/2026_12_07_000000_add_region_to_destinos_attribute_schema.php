<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Añade el atributo `region` (chip en la tarjeta, sin filtro) al attribute_schema de `destinos`.
     * Si la categoría no existe, no hace nada.
     */
    public function up(): void
    {
        DB::table('categories')->where('slug', 'destinos')->update([
            // Esquema escrito aquí, no leído del proveedor: la migración aplica siempre el mismo aunque la constante cambie.
            'attribute_schema' => json_encode([
                ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
                ['key' => 'region', 'label' => 'Región', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
                ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
                ['key' => 'population', 'label' => 'Población', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
                ['key' => 'coordinates', 'label' => 'Coordenadas', 'type' => 'coordinates', 'filterable' => false, 'show_in_card' => false],
            ]),
            'updated_at' => now(),
        ]);
    }

    /**
     * Vuelve al esquema de 4 campos de la activación de la categoría.
     */
    public function down(): void
    {
        DB::table('categories')->where('slug', 'destinos')->update([
            'attribute_schema' => json_encode([
                ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
                ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
                ['key' => 'population', 'label' => 'Población', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
                ['key' => 'coordinates', 'label' => 'Coordenadas', 'type' => 'coordinates', 'filterable' => false, 'show_in_card' => false],
            ]),
            'updated_at' => now(),
        ]);
    }
};

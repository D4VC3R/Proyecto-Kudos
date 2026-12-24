<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Esquema escrito aquí, no leído del proveedor: la migración aplica siempre el mismo aunque la constante cambie.
    private const PREVIOUS_SCHEMA = [
        ['key' => 'kind', 'label' => 'Tipo', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'region', 'label' => 'Región', 'type' => 'string', 'filterable' => false, 'show_in_card' => true],
        ['key' => 'country', 'label' => 'País', 'type' => 'string', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'population', 'label' => 'Población', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'coordinates', 'label' => 'Coordenadas', 'type' => 'coordinates', 'filterable' => false, 'show_in_card' => false],
    ];

    /**
     * Añade al attribute_schema de `destinos` los datos de la ficha que salen de Wikidata, sin filtro ni chip en la tarjeta.
     * Si la categoría no existe, no hace nada.
     */
    public function up(): void
    {
        $this->setSchema([
            ...self::PREVIOUS_SCHEMA,
            ['key' => 'area', 'label' => 'Superficie', 'type' => 'number', 'filterable' => false, 'show_in_card' => false],
            ['key' => 'elevation', 'label' => 'Altitud', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
            ['key' => 'languages', 'label' => 'Idioma oficial', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
            ['key' => 'currencies', 'label' => 'Moneda', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
            ['key' => 'time_zones', 'label' => 'Huso horario', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
            ['key' => 'demonym', 'label' => 'Gentilicio', 'type' => 'string', 'filterable' => false, 'show_in_card' => false],
            ['key' => 'founded', 'label' => 'Fundación', 'type' => 'string', 'filterable' => false, 'show_in_card' => false],
        ]);
    }

    /**
     * Vuelve al esquema anterior. Los datos ya guardados en items.attributes se quedan: sin su campo en el esquema no se pintan.
     */
    public function down(): void
    {
        $this->setSchema(self::PREVIOUS_SCHEMA);
    }

    private function setSchema(array $schema): void
    {
        DB::table('categories')->where('slug', 'destinos')->update([
            'attribute_schema' => json_encode($schema),
            'updated_at' => now(),
        ]);
    }
};

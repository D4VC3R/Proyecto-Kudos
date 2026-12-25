<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ATTRIBUTES = [
        'peliculas' => ['runtime', 'countries', 'original_language'],
        'series' => ['status'],
        'destinos' => ['region'],
    ];

    /**
     * Declara filtrables la duración, el país y el idioma de las películas, el estado de las series y la región de los
     * destinos. Cambia solo esa marca del attribute_schema; si la categoría no existe, no hace nada.
     */
    public function up(): void
    {
        $this->setFilterable(true);
    }

    public function down(): void
    {
        $this->setFilterable(false);
    }

    private function setFilterable(bool $filterable): void
    {
        foreach (self::ATTRIBUTES as $slug => $keys) {
            $schema = json_decode(DB::table('categories')->where('slug', $slug)->value('attribute_schema') ?? '[]', true);

            foreach ($schema as &$attribute) {
                if (in_array($attribute['key'], $keys, true)) {
                    $attribute['filterable'] = $filterable;
                }
            }
            unset($attribute);

            if ($schema !== []) {
                DB::table('categories')->where('slug', $slug)->update([
                    'attribute_schema' => json_encode($schema),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * La búsqueda mira el nombre, el título original y el artista unidos con OR: sin índice en uno de los tres, PostgreSQL
     * no puede usar el de los otros y recorre la tabla entera.
     */
    public function up(): void
    {
        DB::statement("CREATE INDEX items_artist_trgm_idx ON items USING GIN ((attributes->>'artist') gin_trgm_ops)");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS items_artist_trgm_idx');
    }
};

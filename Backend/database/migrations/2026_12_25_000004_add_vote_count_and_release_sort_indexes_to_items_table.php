<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Índices de los órdenes por número de votos y por estreno más reciente de GET /api/items. El de estreno pone al final
     * los ítems sin fecha: el que ya había, (category_id, status, released_at), solo sirve así para el orden ascendente.
     */
    public function up(): void
    {
        DB::statement('CREATE INDEX items_category_id_status_vote_count_index ON items (category_id, status, vote_count)');
        DB::statement('CREATE INDEX items_category_id_status_released_at_desc_index ON items (category_id, status, released_at DESC NULLS LAST)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS items_category_id_status_released_at_desc_index');
        DB::statement('DROP INDEX IF EXISTS items_category_id_status_vote_count_index');
    }
};

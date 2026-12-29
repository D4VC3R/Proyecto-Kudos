<?php

use App\Models\Item;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sin transacción: CREATE INDEX CONCURRENTLY no la admite, y así cada lote suelta sus filas al terminar.
     * Por eso va aparte de la columna: si se corta, se puede repetir.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        Item::fillMissingSearchText();

        DB::statement('DROP INDEX IF EXISTS items_search_text_trgm_idx');
        DB::statement('CREATE INDEX CONCURRENTLY items_search_text_trgm_idx ON items USING GIN (search_text gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS items_search_text_trgm_idx');
    }
};

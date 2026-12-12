<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // El recuento de ítems activos por categoría (portada, GET /categories y el total del ranking) filtra
        // deleted_at IS NULL. Con el índice parcial se resuelve con un index only scan, sin leer las filas del heap.
        DB::statement('CREATE INDEX items_live_category_id_status_index ON items (category_id, status) WHERE deleted_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS items_live_category_id_status_index');
    }
};

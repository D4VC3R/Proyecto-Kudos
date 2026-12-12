<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Redundante: los recuentos por categoría usan el índice parcial items_live_category_id_status_index, y
        // cualquier otra consulta por (category_id, status) la cubren los compuestos que empiezan por esas columnas.
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['category_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->index(['category_id', 'status']);
        });
    }
};

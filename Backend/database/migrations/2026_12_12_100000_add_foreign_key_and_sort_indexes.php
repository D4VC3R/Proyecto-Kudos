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
        // PostgreSQL no indexa las claves foráneas: sin estos índices, el filtro por creador del admin, la
        // exportación de la cuenta y los ON DELETE al borrar un usuario o un ítem recorren la tabla entera.
        Schema::table('items', function (Blueprint $table) {
            $table->index('creator_id');
            // Populares por categoría (onboarding y cola de votación) y orden "recent" del listado público:
            // el índice entrega las filas ya ordenadas y la consulta se corta en el LIMIT sin ordenar en memoria.
            $table->index(['category_id', 'status', 'popularity']);
            $table->index(['category_id', 'status', 'created_at']);
        });

        Schema::table('kudos_transactions', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('list_items', function (Blueprint $table) {
            $table->index('item_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('list_items', function (Blueprint $table) {
            $table->dropIndex(['item_id']);
        });

        Schema::table('kudos_transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['category_id', 'status', 'created_at']);
            $table->dropIndex(['category_id', 'status', 'popularity']);
            $table->dropIndex(['creator_id']);
        });
    }
};

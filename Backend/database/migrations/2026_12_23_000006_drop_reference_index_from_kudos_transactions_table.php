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
        // Ninguna consulta busca movimientos por su referencia (la repetición la evita action_key) y el índice se
        // escribía con cada voto.
        Schema::table('kudos_transactions', function (Blueprint $table) {
            $table->dropIndex(['reference_type', 'reference_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kudos_transactions', function (Blueprint $table) {
            $table->index(['reference_type', 'reference_id']);
        });
    }
};

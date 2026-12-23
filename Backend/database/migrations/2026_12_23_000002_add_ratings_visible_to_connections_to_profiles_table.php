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
        Schema::table('profiles', function (Blueprint $table) {
            // «Mis conexiones pueden ver mis notas», en la ficha de cada título. Apagado por defecto (RGPD, docs/legal/cumplimiento.md §4).
            $table->boolean('ratings_visible_to_connections')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('ratings_visible_to_connections');
        });
    }
};

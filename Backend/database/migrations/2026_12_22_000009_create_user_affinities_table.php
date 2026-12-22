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
        // Personas más afines de cada usuario. Sin modelo propio: la clave primaria es compuesta.
        Schema::create('user_affinities', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('affine_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('percentage');
            $table->unsignedInteger('common');
            $table->timestamp('calculated_at');

            $table->primary(['user_id', 'affine_user_id']);
            // Al recalcular o borrar a alguien hay que encontrar las listas ajenas en las que sale.
            $table->index('affine_user_id');
        });

        // Huella de los votos con los que se hizo el último cálculo; null si está pendiente.
        Schema::table('users', function (Blueprint $table) {
            $table->char('affinity_signature', 32)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('affinity_signature');
        });

        Schema::dropIfExists('user_affinities');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nota de 0 a 100. score (0–10) se mantiene para poder volver a la imagen anterior.
     */
    public function up(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->smallInteger('rating')->nullable();
        });

        DB::statement('ALTER TABLE votes ADD CONSTRAINT votes_rating_check CHECK (rating BETWEEN 0 AND 100)');

        // Sin tocar updated_at: ordena las valoraciones recientes de las recomendaciones
        DB::table('votes')->whereNotNull('score')->update(['rating' => DB::raw('score * 10')]);
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropColumn('rating');
        });
    }
};

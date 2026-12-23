<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Primera vez que la lista se hizo pública.
        Schema::table('lists', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable();
        });

        // De las que ya son públicas no se sabe cuándo se publicaron. Con null, ocultarlas y volver a publicarlas las haría nuevas.
        DB::table('lists')->where('visibility', 'public')->update(['published_at' => DB::raw('created_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lists', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
    }
};

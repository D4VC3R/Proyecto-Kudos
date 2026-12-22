<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una fila sin nota es un título pendiente, que entra en la wishlist.
     */
    public function up(): void
    {
        Schema::table('vote_import_rows', function (Blueprint $table) {
            $table->decimal('rating', 5, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('vote_import_rows')->whereNull('rating')->delete();

        Schema::table('vote_import_rows', function (Blueprint $table) {
            $table->decimal('rating', 5, 2)->nullable(false)->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            // El nombre normalizado para la búsqueda (App\Support\SearchText). La rellena la migración siguiente. Admite
            // null porque la versión anterior de la aplicación inserta personas sin ella.
            $table->text('search_text')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn('search_text');
        });
    }
};

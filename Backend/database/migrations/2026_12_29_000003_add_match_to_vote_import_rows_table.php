<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vote_import_rows', function (Blueprint $table) {
            // {name, year, thumb} del título encontrado: si no está en Kudos, no hay otro sitio de donde sacarlos.
            $table->jsonb('match')->nullable();
            // El título del archivo y el encontrado, normalizados (App\Support\SearchText).
            $table->text('search_text')->nullable();
        });
    }

    public function down(): void
    {
        // La versión anterior no conoce este estado y tampoco las importaría.
        DB::table('vote_import_rows')->where('status', 'discarded')->update(['status' => 'not_imported']);

        Schema::table('vote_import_rows', function (Blueprint $table) {
            $table->dropColumn(['match', 'search_text']);
        });
    }
};

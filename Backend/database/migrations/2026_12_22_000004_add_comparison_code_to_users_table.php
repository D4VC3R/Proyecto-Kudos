<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Código del enlace «Compara tus gustos»; null si no hay ninguno. Va en claro porque su dueño lo vuelve a consultar.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('comparison_code', 20)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('comparison_code');
        });
    }
};

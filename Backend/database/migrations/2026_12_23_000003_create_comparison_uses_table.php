<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comparaciones vistas cada día con un enlace, para kudos:metrics. Solo el recuento, sin decir de quién: así no hay
     * datos personales que exportar ni que borrar con la cuenta.
     */
    public function up(): void
    {
        Schema::create('comparison_uses', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('uses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comparison_uses');
    }
};

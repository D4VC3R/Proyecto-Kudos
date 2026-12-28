<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuándo se retiraron las imágenes del ítem porque lo pidió su titular. Con fecha, el catálogo no las vuelve a descargar.
     */
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->timestampTz('images_withdrawn_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('images_withdrawn_at');
        });
    }
};

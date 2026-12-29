<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->timestamp('gallery_synced_at')->nullable();
            // Páginas de Commons de las fotos que un destino no debe volver a mostrar.
            $table->jsonb('discarded_photos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['gallery_synced_at', 'discarded_photos']);
        });
    }
};

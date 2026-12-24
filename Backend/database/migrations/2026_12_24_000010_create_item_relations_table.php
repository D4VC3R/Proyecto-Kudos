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
        Schema::create('item_relations', function (Blueprint $table) {
            $table->foreignUuid('item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('target_wikidata_id', 16);

            $table->primary(['item_id', 'type', 'target_wikidata_id']);
            // Las relaciones inversas y la saga se buscan por el QID de destino.
            $table->index(['target_wikidata_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_relations');
    }
};

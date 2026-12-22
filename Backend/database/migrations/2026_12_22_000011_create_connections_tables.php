<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Ninguna tabla tiene modelo propio: las claves primarias son compuestas.
     */
    public function up(): void
    {
        // Quién ha pulsado «Conectar» y aún no es correspondido. Al conectar se borra.
        Schema::create('connection_interests', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('target_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_id', 'target_id']);
            $table->index('target_id');
        });

        // Una fila por pareja, con el id menor en user_a_id.
        Schema::create('connections', function (Blueprint $table) {
            $table->foreignUuid('user_a_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('user_b_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_a_id', 'user_b_id']);
            $table->index('user_b_id');
        });
        DB::statement('ALTER TABLE connections ADD CONSTRAINT connections_ordered_pair CHECK (user_a_id < user_b_id)');

        // Quién rompió con quién: la otra persona no lo ve en «Almas gemelas» durante un tiempo.
        Schema::create('connection_breaks', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('target_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_id', 'target_id']);
            $table->index('target_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('connection_breaks');
        Schema::dropIfExists('connections');
        Schema::dropIfExists('connection_interests');
    }
};

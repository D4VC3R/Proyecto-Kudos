<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Ninguna restricción de `messages` depende de `body`: al fallar un CHECK o un NOT NULL,
     * PostgreSQL escribe la fila entera en el error, y con ella el texto acabaría en los logs.
     */
    public function up(): void
    {
        // Como connections, con el id menor en user_a_id. Al romper la conexión se cierra (closed_at), y si vuelven a
        // conectar se abre otra: por eso la pareja solo es única entre las abiertas.
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_a_id')->index()->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('user_b_id')->index()->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('last_position')->default(0);
            $table->unsignedInteger('user_a_read_position')->default(0);
            $table->unsignedInteger('user_b_read_position')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
        });
        DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_ordered_pair CHECK (user_a_id < user_b_id)');
        DB::statement('CREATE UNIQUE INDEX conversations_open_unique ON conversations (user_a_id, user_b_id) WHERE closed_at IS NULL');

        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sender_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('client_id');
            $table->unsignedInteger('position');
            $table->string('body', 1000);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['conversation_id', 'position']);
            $table->unique(['sender_id', 'conversation_id', 'client_id']);
        });

        // Solo en los reportes de mensajes: lo único que la administración ve de una conversación.
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignUuid('message_author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('message_copy')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('message_author_id');
            $table->dropColumn('message_copy');
        });
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};

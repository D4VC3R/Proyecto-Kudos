<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Quien borra su cuenta deja un hueco (null) en la conversación que conserva la otra persona. Las FK
     * siguen en cascada: lo que no se haya vaciado antes de borrar la cuenta se borra con ella, como hasta ahora.
     */
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->uuid('user_a_id')->nullable()->change();
            $table->uuid('user_b_id')->nullable()->change();
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->uuid('sender_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations. Las conversaciones con un hueco no caben en el esquema anterior: se borran con sus mensajes.
     */
    public function down(): void
    {
        DB::table('conversations')->whereNull('user_a_id')->orWhereNull('user_b_id')->delete();

        Schema::table('messages', function (Blueprint $table) {
            $table->uuid('sender_id')->nullable(false)->change();
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->uuid('user_a_id')->nullable(false)->change();
            $table->uuid('user_b_id')->nullable(false)->change();
        });
    }
};

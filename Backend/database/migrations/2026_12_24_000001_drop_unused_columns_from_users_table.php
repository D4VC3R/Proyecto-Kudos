<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lo que queda de cuando la cuenta tenía un nombre aparte y el correo se verificaba.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable(false)->change();
            $table->dropColumn(['name', 'email_verified_at']);
        });

        Schema::dropIfExists('password_reset_tokens');
    }

    /**
     * Los nombres, las fechas de verificación y los tokens originales no se recuperan. El nombre es el de usuario, como
     * en las cuentas nuevas, y la fecha, la del alta: sin ella, la versión anterior bloquea la cuenta.
     */
    public function down(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable()->change();
            $table->string('name')->nullable();
            $table->timestamp('email_verified_at')->nullable();
        });

        DB::table('users')->update(['name' => DB::raw('username'), 'email_verified_at' => DB::raw('created_at')]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
        });
    }
};

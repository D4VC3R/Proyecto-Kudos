<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PREFERENCES = ['push_connections', 'push_messages', 'push_releases'];

    public function up(): void
    {
        // Un navegador con las push activadas. `endpoint` es único: un navegador solo avisa a una cuenta.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('endpoint', 1024)->unique();
            $table->string('p256dh', 87);
            $table->string('auth', 22);
            $table->timestamps();
        });

        Schema::table('profiles', function (Blueprint $table) {
            // null: aún no ha elegido. Cuenta como desactivada, y se activa al dar de alta el primer dispositivo.
            foreach (self::PREFERENCES as $preference) {
                $table->boolean($preference)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(self::PREFERENCES);
        });

        Schema::dropIfExists('push_subscriptions');
    }
};

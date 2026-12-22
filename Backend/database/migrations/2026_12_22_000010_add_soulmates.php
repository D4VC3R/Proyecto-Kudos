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
        Schema::table('profiles', function (Blueprint $table) {
            // «Almas gemelas». Apagado por defecto (RGPD, docs/legal/cumplimiento.md §4).
            $table->boolean('soulmates_enabled')->default(false);
            // Cuándo cambió la fecha de nacimiento a otro grupo de edad: solo se permite una vez.
            $table->timestamp('age_group_changed_at')->nullable();
            // Grupo de la última fecha si se ha borrado: así, borrarla y poner otra también cuenta como cambio.
            $table->string('last_age_group', 10)->nullable();
        });

        // Personas descartadas en «Almas gemelas». Sin modelo propio: la clave primaria es compuesta.
        Schema::create('soulmate_dismissals', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('dismissed_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_id', 'dismissed_user_id']);
            // Al borrar una cuenta, la FK busca quién la había descartado.
            $table->index('dismissed_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('soulmate_dismissals');

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['soulmates_enabled', 'age_group_changed_at', 'last_age_group']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // «Completa tu Kudos», la lista de la portada: si se ha cerrado y si ya se ha decidido qué se comparte.
        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('getting_started_dismissed')->default(false);
            $table->boolean('social_settings_decided')->default(false);
        });

        // Quien ya tenía algo activado ya decidió; quien no, no se sabe, y se le pregunta.
        DB::table('profiles')
            ->whereAny(
                ['is_public', 'show_dna', 'soulmates_enabled', 'wishlist_matches_enabled', 'ratings_visible_to_connections'],
                true,
            )
            ->update(['social_settings_decided' => true]);
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['getting_started_dismissed', 'social_settings_decided']);
        });
    }
};

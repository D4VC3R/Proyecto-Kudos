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
        Schema::create('people', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary(); // el de TMDB
            $table->string('name');
            $table->string('photo_path')->nullable();
            $table->string('slug')->nullable()->unique();
            $table->text('biography')->nullable();
            $table->string('biography_source')->nullable();
            $table->text('biography_url')->nullable();
            $table->date('birthday')->nullable();
            $table->date('deathday')->nullable();
            $table->text('place_of_birth')->nullable();
            $table->timestamp('last_synced_at')->index();
            $table->timestamp('profile_synced_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('item_credits', function (Blueprint $table) {
            $table->foreignUuid('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->index()->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->text('character')->nullable();
            $table->unsignedSmallInteger('position')->nullable();

            $table->primary(['item_id', 'person_id', 'role']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_credits');
        Schema::dropIfExists('people');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Importaciones de valoraciones de otros servicios. Las filas del archivo son temporales: se borran al terminar.
     */
    public function up(): void
    {
        Schema::create('vote_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('status', 20)->default('matching');
            $table->smallInteger('scale');
            $table->decimal('max_rating', 5, 2);
            $table->unsignedSmallInteger('created_items')->default(0);
            $table->jsonb('summary');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        // Una importación en curso por usuario, también con dos peticiones a la vez
        DB::statement("CREATE UNIQUE INDEX vote_imports_active_unique ON vote_imports (user_id) WHERE status IN ('matching', 'ready', 'importing')");

        Schema::create('vote_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('vote_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->smallInteger('year')->nullable();
            $table->string('category', 50)->nullable();
            $table->string('imdb_id', 20)->nullable();
            $table->decimal('rating', 5, 2);
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_id')->nullable();
            $table->jsonb('candidates')->nullable();

            $table->unique(['vote_import_id', 'position']);
            $table->index(['vote_import_id', 'status', 'position']);
            $table->index('item_id');
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->timestamp('imported_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropColumn('imported_at');
        });

        Schema::dropIfExists('vote_import_rows');
        Schema::dropIfExists('vote_imports');
    }
};

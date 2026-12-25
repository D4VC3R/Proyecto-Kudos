<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Impide las valoraciones sin nota, las notas en otros tipos de voto y los títulos sin categoría o sin slug, y
     * retira el tipo skip. No corrige las filas que incumplen: se detiene antes de cambiar nada y dice cuáles son.
     */
    public function up(): void
    {
        $this->ensureNoInvalidRows();

        // Sin tocar updated_at: cuenta como actividad en las métricas de uso
        DB::table('votes')->where('type', 'skip')->update(['type' => 'not_interested']);

        DB::statement('ALTER TABLE votes DROP CONSTRAINT votes_type_check');
        DB::statement("ALTER TABLE votes ADD CONSTRAINT votes_type_check CHECK (type IN ('vote', 'want', 'not_interested'))");
        DB::statement("ALTER TABLE votes ADD CONSTRAINT votes_rating_by_type_check CHECK ((type = 'vote') = (rating IS NOT NULL))");

        Schema::table('items', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->uuid('category_id')->nullable(false)->change();
            $table->string('slug')->nullable(false)->change();
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
        });
    }

    /**
     * Los skip convertidos se quedan en not_interested, que significa lo mismo.
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->uuid('category_id')->nullable()->change();
            $table->string('slug')->nullable()->change();
            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
        });

        DB::statement('ALTER TABLE votes DROP CONSTRAINT votes_rating_by_type_check');
        DB::statement('ALTER TABLE votes DROP CONSTRAINT votes_type_check');
        DB::statement("ALTER TABLE votes ADD CONSTRAINT votes_type_check CHECK (type IN ('vote', 'skip', 'want', 'not_interested'))");
    }

    private function ensureNoInvalidRows(): void
    {
        $invalid = collect([
            'Valoraciones sin nota o votos de otro tipo con nota' => DB::table('votes')->whereRaw("(type = 'vote') <> (rating IS NOT NULL)"),
            'Títulos sin categoría' => DB::table('items')->whereNull('category_id'),
            'Títulos sin slug' => DB::table('items')->whereNull('slug'),
        ])
            ->map(fn ($query) => $query->pluck('id')->implode(', '))
            ->filter()
            ->map(fn (string $ids, string $problem) => "- {$problem}: {$ids}");

        if ($invalid->isNotEmpty()) {
            throw new RuntimeException("Hay filas que incumplen las reglas nuevas. Corrígelas y repite la migración:\n".$invalid->implode("\n"));
        }
    }
};

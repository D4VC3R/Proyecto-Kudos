<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deja la nota solo en rating y pasa las medias de los ítems a la escala de 0 a 100.
     */
    public function up(): void
    {
        // score es el dato de referencia: una imagen anterior pudo escribirlo sin actualizar rating.
        // Sin tocar updated_at: ordena las valoraciones recientes de las recomendaciones.
        DB::statement('UPDATE votes SET rating = score * 10 WHERE rating IS DISTINCT FROM score * 10');

        Schema::table('votes', function (Blueprint $table) {
            $table->dropColumn('score');
        });

        // Un decimal menos que antes, para no cambiar la precisión ni, con ella, los empates del ranking
        $this->scaleAverages('* 10', 1, 3);
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->decimal('score', 4, 1)->nullable();
        });

        DB::statement('UPDATE votes SET score = rating / 10.0 WHERE rating IS NOT NULL');

        $this->scaleAverages('/ 10', 2, 4);
    }

    private function scaleAverages(string $operation, int $averageDecimals, int $bayesDecimals): void
    {
        DB::statement("UPDATE items SET vote_avg = round((vote_avg {$operation})::numeric, {$averageDecimals}),
            bayes_score = round((bayes_score {$operation})::numeric, {$bayesDecimals}) WHERE vote_count > 0");
    }
};

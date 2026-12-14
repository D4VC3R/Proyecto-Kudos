<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // El login ya no emite tokens y el frontend ya no los envía, así que tampoco se programa su purga:
        // se borran aquí los que queden de antes para que no se queden en la tabla para siempre.
        // La tabla se mantiene: la imagen anterior todavía la usa si hay que volver atrás.
        DB::table('personal_access_tokens')->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Los tokens borrados no se pueden recuperar. Con la imagen anterior, el siguiente login crea uno nuevo.
    }
};

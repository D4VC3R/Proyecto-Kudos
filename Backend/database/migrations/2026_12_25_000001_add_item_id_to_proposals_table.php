<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El título que salió de cada propuesta aceptada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->foreignUuid('item_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        // Las ya aceptadas se unen por autor, nombre y categoría, solo si no hay duda: una única propuesta y un único
        // título, contando los borrados. PostgreSQL no tiene MIN para uuid, de ahí el paso por texto.
        DB::statement(<<<'SQL'
            UPDATE proposals SET item_id = matches.item_id
            FROM (
                SELECT MIN(proposals.id::text)::uuid AS proposal_id, MIN(items.id::text)::uuid AS item_id
                FROM proposals
                JOIN items USING (creator_id, name, category_id)
                WHERE proposals.status = 'accepted'
                GROUP BY creator_id, name, category_id
                HAVING COUNT(*) = 1
            ) AS matches
            WHERE proposals.id = matches.proposal_id
            SQL);
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_id');
        });
    }
};

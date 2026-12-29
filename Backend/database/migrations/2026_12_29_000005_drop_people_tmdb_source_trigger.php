<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quita el disparador que añadía la fuente de TMDB a las personas que guardaba la versión de la aplicación anterior a
 * `person_sources`. Ya no hay que volver a ella.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER people_add_tmdb_source ON people; DROP FUNCTION add_tmdb_source_to_person()');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // La vuelta atrás de la migración del id propio da por hecho que existen.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION add_tmdb_source_to_person() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                replaced_id bigint := (SELECT person_id FROM person_sources WHERE provider = 'tmdb' AND external_id = NEW.id::text);
            BEGIN
                UPDATE item_credits SET person_id = NEW.id WHERE person_id = replaced_id;
                DELETE FROM people WHERE id = replaced_id;
                INSERT INTO person_sources (person_id, provider, external_id) VALUES (NEW.id, 'tmdb', NEW.id);
                RETURN NULL;
            END $$;
            CREATE TRIGGER people_add_tmdb_source AFTER INSERT ON people
                FOR EACH ROW WHEN (NEW.id < 1000000000) EXECUTE FUNCTION add_tmdb_source_to_person();
            SQL);
    }
};

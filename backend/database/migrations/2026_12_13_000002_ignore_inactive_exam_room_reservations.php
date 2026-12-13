<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceOverlapFunction(
            "AND e.deleted_at IS NULL AND UPPER(e.estado) NOT IN ('CANCELADO', 'FINALIZADO')"
        );
    }

    public function down(): void
    {
        $this->replaceOverlapFunction('');
    }

    private function replaceOverlapFunction(string $activeExamFilter): void
    {
        if (DB::getDriverName() !== 'pgsql' || !DB::selectOne(
            "SELECT to_regprocedure('public.fn_validar_solapamiento_ambiente()') AS fn"
        )->fn) {
            return;
        }

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION public.fn_validar_solapamiento_ambiente()
            RETURNS trigger
            LANGUAGE plpgsql
            AS \$function\$
            DECLARE
                v_inicio_nuevo TIMESTAMP;
                v_fin_nuevo TIMESTAMP;
            BEGIN
                SELECT fecha + hora_inicio,
                       fecha + hora_inicio + duracion_minutos * INTERVAL '1 minute'
                INTO v_inicio_nuevo, v_fin_nuevo
                FROM examen
                WHERE id_examen = NEW.id_examen;

                IF EXISTS (
                    SELECT 1
                    FROM asignacion_ambiente aa
                    JOIN examen e ON e.id_examen = aa.id_examen
                    WHERE aa.id_ambiente = NEW.id_ambiente
                      AND aa.id_asignacion_ambiente <> NEW.id_asignacion_ambiente
                      {$activeExamFilter}
                      AND e.fecha + e.hora_inicio < v_fin_nuevo
                      AND e.fecha + e.hora_inicio + e.duracion_minutos * INTERVAL '1 minute' > v_inicio_nuevo
                ) THEN
                    RAISE EXCEPTION
                        'El ambiente ya está asignado a otro examen en un horario que se superpone.';
                END IF;

                RETURN NEW;
            END;
            \$function\$;
            SQL);
    }
};

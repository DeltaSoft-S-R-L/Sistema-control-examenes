<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CONDICION_ANTERIOR = "IF v_estado_ambiente <> 'DISPONIBLE' THEN";

    private const CONDICION_ACTUAL = "IF v_estado_ambiente NOT IN ('DISPONIBLE', 'OCUPADO') THEN";

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE public.ambiente DROP CONSTRAINT IF EXISTS ck_ambiente_estado');
        DB::statement("ALTER TABLE public.ambiente ADD CONSTRAINT ck_ambiente_estado CHECK (estado IN ('DISPONIBLE', 'NO_DISPONIBLE', 'OCUPADO'))");

        $this->actualizarValidacionIngreso(self::CONDICION_ANTERIOR, self::CONDICION_ACTUAL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE public.ambiente DROP CONSTRAINT IF EXISTS ck_ambiente_estado');
        DB::statement("ALTER TABLE public.ambiente ADD CONSTRAINT ck_ambiente_estado CHECK (estado IN ('DISPONIBLE', 'NO_DISPONIBLE'))");

        $this->actualizarValidacionIngreso(self::CONDICION_ACTUAL, self::CONDICION_ANTERIOR);
    }

    private function actualizarValidacionIngreso(string $anterior, string $actual): void
    {
        // El esquema inicial instala el trigger. Una base creada solo con migraciones puede carecer de él.
        $funcion = DB::selectOne("SELECT pg_get_functiondef(to_regprocedure('public.fn_validar_ingreso()')) AS definicion");
        $definicion = $funcion->definicion;

        if ($definicion === null || str_contains($definicion, $actual)) {
            return;
        }

        if (substr_count($definicion, $anterior) !== 1) {
            throw new RuntimeException('La función fn_validar_ingreso tiene una condición de ambiente inesperada.');
        }

        DB::unprepared(str_replace($anterior, $actual, $definicion));
    }
};

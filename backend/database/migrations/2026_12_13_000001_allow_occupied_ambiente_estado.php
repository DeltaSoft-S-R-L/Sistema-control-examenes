<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE ambiente DROP CONSTRAINT IF EXISTS ck_ambiente_estado');
        DB::statement(
            "ALTER TABLE ambiente ADD CONSTRAINT ck_ambiente_estado CHECK (estado IN ('DISPONIBLE', 'OCUPADO', 'NO_DISPONIBLE'))"
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE ambiente DROP CONSTRAINT IF EXISTS ck_ambiente_estado');
        DB::table('ambiente')
            ->where('estado', 'OCUPADO')
            ->update(['estado' => DB::raw('estado_administrativo')]);
        DB::statement(
            "ALTER TABLE ambiente ADD CONSTRAINT ck_ambiente_estado CHECK (estado IN ('DISPONIBLE', 'NO_DISPONIBLE'))"
        );
    }
};

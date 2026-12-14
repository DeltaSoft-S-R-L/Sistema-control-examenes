<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $docentesPorAsignatura = DB::table('docente_asignatura as da')
            ->join('usuario as u', 'u.id_usuario', '=', 'da.id_usuario')
            ->join('rol as r', 'r.id_rol', '=', 'u.id_rol')
            ->where('r.nombre', 'DOCENTE')
            ->where('u.estado', 'ACTIVO')
            ->whereNull('u.deleted_at')
            ->groupBy('da.id_asignatura')
            ->havingRaw('COUNT(DISTINCT da.id_usuario) = 1')
            ->selectRaw('da.id_asignatura, MIN(da.id_usuario) AS id_docente')
            ->get()
            ->mapWithKeys(fn (object $fila): array => [(int) $fila->id_asignatura => (int) $fila->id_docente]);

        if ($docentesPorAsignatura->isEmpty()) {
            return;
        }

        DB::table('examen')
            ->whereNull('id_docente')
            ->whereIn('id_asignatura', $docentesPorAsignatura->keys())
            ->orderBy('id_examen')
            ->get(['id_examen', 'id_asignatura'])
            ->each(function (object $examen) use ($docentesPorAsignatura): void {
                DB::table('examen')
                    ->where('id_examen', $examen->id_examen)
                    ->whereNull('id_docente')
                    ->update(['id_docente' => $docentesPorAsignatura[$examen->id_asignatura]]);
            });
    }

    public function down(): void
    {
    }
};

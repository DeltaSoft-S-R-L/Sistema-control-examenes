<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ControladorAccesoService
{
    public function examenesAsignados(int $idUsuario): Builder
    {
        return DB::table('controlador_examen')
            ->where('id_usuario', $idUsuario)
            ->whereNotNull('id_asignacion_ambiente')
            ->select('id_examen')
            ->distinct();
    }

    public function asignacionesAmbiente(int $idUsuario, ?int $idExamen = null): Builder
    {
        return DB::table('controlador_examen')
            ->where('id_usuario', $idUsuario)
            ->whereNotNull('id_asignacion_ambiente')
            ->when($idExamen !== null, fn ($query) => $query->where('id_examen', $idExamen))
            ->select('id_asignacion_ambiente')
            ->distinct();
    }

    public function ambientesFisicos(int $idUsuario): Builder
    {
        return DB::table('controlador_examen as ca')
            ->join('asignacion_ambiente as aa', function ($join) {
                $join->on('aa.id_asignacion_ambiente', '=', 'ca.id_asignacion_ambiente')
                    ->on('aa.id_examen', '=', 'ca.id_examen');
            })
            ->where('ca.id_usuario', $idUsuario)
            ->select('aa.id_ambiente')
            ->distinct();
    }

    public function puedeAccederExamen(int $idUsuario, int $idExamen): bool
    {
        return DB::table('controlador_examen as ca')
            ->join('asignacion_ambiente as aa', function ($join) {
                $join->on('aa.id_asignacion_ambiente', '=', 'ca.id_asignacion_ambiente')
                    ->on('aa.id_examen', '=', 'ca.id_examen');
            })
            ->where('ca.id_usuario', $idUsuario)
            ->where('ca.id_examen', $idExamen)
            ->exists();
    }

    public function puedeAccederAmbiente(int $idUsuario, int $idExamen, int $idAsignacionAmbiente): bool
    {
        return DB::table('controlador_examen as ca')
            ->join('asignacion_ambiente as aa', function ($join) {
                $join->on('aa.id_asignacion_ambiente', '=', 'ca.id_asignacion_ambiente')
                    ->on('aa.id_examen', '=', 'ca.id_examen');
            })
            ->where('ca.id_usuario', $idUsuario)
            ->where('ca.id_examen', $idExamen)
            ->where('ca.id_asignacion_ambiente', $idAsignacionAmbiente)
            ->exists();
    }

    public function puedeAccederIncidencia(int $idUsuario, ?int $idExamen, ?int $idAsignacionAmbiente): bool
    {
        if ($idExamen === null || $idAsignacionAmbiente === null) {
            return false;
        }

        return $this->puedeAccederAmbiente($idUsuario, $idExamen, $idAsignacionAmbiente);
    }
}

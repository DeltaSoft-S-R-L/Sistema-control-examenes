<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ControladorAccesoService
{
    public function examenesAsignados(int $idUsuario): Builder
    {
        return $this->asignacionesValidas($idUsuario)
            ->select('ca.id_examen')
            ->distinct();
    }

    public function asignacionesAmbiente(int $idUsuario, ?int $idExamen = null): Builder
    {
        return $this->asignacionesValidas($idUsuario)
            ->when($idExamen !== null, fn ($query) => $query->where('ca.id_examen', $idExamen))
            ->select('ca.id_asignacion_ambiente')
            ->distinct();
    }

    public function asignacionesDelRegistro(int $idUsuario, string $tabla): Builder
    {
        return $this->asignacionesAmbiente($idUsuario)
            ->whereColumn('ca.id_examen', "{$tabla}.id_examen");
    }

    private function asignacionesValidas(int $idUsuario): Builder
    {
        return DB::table('controlador_examen as ca')
            ->join('asignacion_ambiente as aa', function ($join) {
                $join->on('aa.id_asignacion_ambiente', '=', 'ca.id_asignacion_ambiente')
                    ->on('aa.id_examen', '=', 'ca.id_examen');
            })
            ->where('ca.id_usuario', $idUsuario);
    }

    public function ambientesFisicos(int $idUsuario): Builder
    {
        return $this->asignacionesValidas($idUsuario)
            ->select('aa.id_ambiente')
            ->distinct();
    }

    public function puedeAccederExamen(int $idUsuario, int $idExamen): bool
    {
        return $this->asignacionesValidas($idUsuario)
            ->where('ca.id_examen', $idExamen)
            ->exists();
    }

    public function puedeAccederAmbiente(int $idUsuario, int $idExamen, int $idAsignacionAmbiente): bool
    {
        return $this->asignacionesValidas($idUsuario)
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

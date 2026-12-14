<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ControladorDisponibilidadService
{
    /**
     * Devuelve el primer intervalo conflictivo por controlador. Solo incluye
     * horario, sin datos del examen, materia o docente que lo originó.
     *
     * @param array<int> $idUsuarios
     * @return array<int, array{fecha: string, hora_inicio: string, fecha_fin: string, hora_fin: string}>
     */
    public function conflictos(
        array $idUsuarios,
        string $fecha,
        string $horaInicio,
        int $duracionMinutos,
        ?int $excluirExamenId = null,
        ?int $excluirAsignacionId = null
    ): array {
        $idUsuarios = array_values(array_unique(array_filter(array_map('intval', $idUsuarios))));
        if ($idUsuarios === []) {
            return [];
        }

        $zona = config('app.timezone', 'America/La_Paz');
        $inicioNuevo = CarbonImmutable::parse("{$fecha} {$horaInicio}", $zona);
        $finNuevo = $inicioNuevo->addMinutes($duracionMinutos);
        // La duración máxima es de cinco horas, por lo que un examen del día
        // anterior es el único que puede cruzar la medianoche hacia el intervalo.
        $desde = $inicioNuevo->subDay()->toDateString();
        $hastaExclusivo = $finNuevo->startOfDay()->addDay()->toDateString();
        $asignaciones = DB::table('controlador_examen as ce')
            ->join('examen as e', 'e.id_examen', '=', 'ce.id_examen')
            ->join('asignacion_ambiente as aa', function ($join) {
                $join->on('aa.id_asignacion_ambiente', '=', 'ce.id_asignacion_ambiente')
                    ->on('aa.id_examen', '=', 'ce.id_examen');
            })
            ->whereIn('ce.id_usuario', $idUsuarios)
            ->where('e.fecha', '>=', $desde)
            ->where('e.fecha', '<', $hastaExclusivo)
            ->whereNull('e.deleted_at')
            ->whereRaw('UPPER(e.estado) <> ?', ['CANCELADO'])
            ->when($excluirExamenId !== null, fn ($query) => $query->where('e.id_examen', '<>', $excluirExamenId))
            ->when($excluirAsignacionId !== null, fn ($query) => $query->where('ce.id_controlador_examen', '<>', $excluirAsignacionId))
            ->orderBy('e.fecha')
            ->orderBy('e.hora_inicio')
            ->get([
                'ce.id_usuario',
                'e.fecha',
                'e.hora_inicio',
                'e.duracion_minutos',
            ]);

        $conflictos = [];
        foreach ($asignaciones as $asignacion) {
            $idUsuario = (int) $asignacion->id_usuario;
            if (isset($conflictos[$idUsuario])) {
                continue;
            }

            $inicioExistente = CarbonImmutable::parse(
                substr((string) $asignacion->fecha, 0, 10).' '.$asignacion->hora_inicio,
                $zona
            );
            $finExistente = $inicioExistente->addMinutes((int) $asignacion->duracion_minutos);

            // Intervalos semiabiertos: si uno termina exactamente cuando el
            // siguiente empieza, son consecutivos y no generan conflicto.
            if ($inicioNuevo->lt($finExistente) && $finNuevo->gt($inicioExistente)) {
                $conflictos[$idUsuario] = [
                    'fecha' => $inicioExistente->toDateString(),
                    'hora_inicio' => $inicioExistente->format('H:i'),
                    'fecha_fin' => $finExistente->toDateString(),
                    'hora_fin' => $finExistente->format('H:i'),
                ];
            }
        }

        return $conflictos;
    }
}
